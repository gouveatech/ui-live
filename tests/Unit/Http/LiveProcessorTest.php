<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Http;

use GouveaTech\UiLive\Authorization\CallbackAuthorizer;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Http\LiveRequestLimits;
use GouveaTech\UiLive\Http\LiveResult;
use GouveaTech\UiLive\Http\LiveSubmission;
use GouveaTech\UiLive\State\Values;
use GouveaTech\UiLive\Tests\Support\LiveTestCase;
use GouveaTech\UiLive\Tests\Support\NoteComponent;

final class LiveProcessorTest extends LiveTestCase
{
    /** @param array<string, string> $fields */
    private function submit(array $fields, LiveContext $context, ?CallbackAuthorizer $authorizer = null): LiveResult
    {
        return $this->processor($authorizer)->process(LiveSubmission::parse(http_build_query($fields), new LiveRequestLimits()), $context);
    }

    /** @param array<string, string> $fields */
    private function failure(array $fields, LiveContext $context, ?CallbackAuthorizer $authorizer = null): LiveFailure
    {
        try {
            $this->submit($fields, $context, $authorizer);
        } catch (LiveRequestException $refused) {
            return $refused->failure;
        }
        self::fail('The submission was accepted.');
    }

    public function testRunsARegisteredActionWithTheVerifiedState(): void
    {
        $context = $this->context();
        $result = $this->submit($this->fields($context, ['edits' => 2]), $context);
        self::assertSame(3, $result->state->int('edits'));
        self::assertSame('edit', $result->action);
        self::assertSame('note', $result->id);
        self::assertSame([['edit', 'acme']], NoteComponent::$calls);
    }

    public function testAppliesWritableFieldsAndActionArguments(): void
    {
        $context = $this->context();
        $result = $this->submit(['title' => 'Novo título', 'color' => 'green', 'pinned' => '1'] + $this->fields($context, [], 'tag?name=urgente'), $context);
        self::assertSame('Novo título', $result->state->string('title'));
        self::assertSame('green', $result->state->string('color'));
        self::assertTrue($result->state->bool('pinned'));
        self::assertSame(['urgente'], $result->state->list('tags'));
        $refresh = $this->submit(['title' => 'Só atualizar'] + $this->fields($context, [], '$refresh'), $context);
        self::assertSame('Só atualizar', $refresh->state->string('title'));
        self::assertSame([], NoteComponent::$calls, 'a refresh runs no action');
    }

    public function testMassAssignmentOfServerOnlyOrUnknownPropertiesIsRefused(): void
    {
        $context = $this->context();
        foreach (['owner' => '999', 'edits' => '5', 'ratio' => '1', 'tags' => 'x', 'meta' => 'x', 'isAdmin' => '1', 'constructor' => 'x'] as $name => $value) {
            self::assertSame(LiveFailure::MassAssignment, $this->failure([$name => $value] + $this->fields($context), $context), $name);
        }
        self::assertSame([], NoteComponent::$calls);
    }

    public function testInvalidValuesAreRefused(): void
    {
        $context = $this->context();
        self::assertSame(LiveFailure::InvalidInput, $this->failure(['color' => 'red'] + $this->fields($context), $context));
        self::assertSame(LiveFailure::InvalidInput, $this->failure(['title' => str_repeat('a', 81)] + $this->fields($context), $context));
        self::assertSame(LiveFailure::InvalidInput, $this->failure(['pinned' => 'maybe'] + $this->fields($context), $context));
        self::assertSame(LiveFailure::InvalidInput, $this->failure($this->fields($context, [], 'tag?name=UPPER'), $context));
        self::assertSame(LiveFailure::InvalidInput, $this->failure($this->fields($context, [], 'tag?other=x'), $context));
        self::assertSame(LiveFailure::InvalidInput, $this->failure($this->fields($context, ['tags' => ['a', 'b', 'c']], 'tag?name=d'), $context), 'the list limit applies to handler results');
        self::assertSame(LiveFailure::InvalidInput, $this->failure($this->fields($context, [], 'broken'), $context), 'a handler signals a user error');
    }

    public function testOnlyRegisteredActionsCanRun(): void
    {
        $context = $this->context();
        foreach (['dangerous', 'render', 'mount', 'schema', 'actions', 'name', 'handler', 'missing'] as $method) {
            self::assertSame(LiveFailure::UnknownAction, $this->failure($this->fields($context, [], $method), $context), $method);
        }
        self::assertSame(LiveFailure::UnknownComponent, $this->failure(['_gt_live' => 'test.unknown'] + $this->fields($context), $context));
    }

    public function testProtectedActionsAreAuthorizedOnEveryCallAndDeniedByDefault(): void
    {
        $context = $this->context(attributes: ['role' => 'viewer']);
        self::assertSame(LiveFailure::Forbidden, $this->failure($this->fields($context, [], 'transfer?to=7'), $context), 'DenyAll is the default');
        $seen = [];
        $authorizer = new CallbackAuthorizer(static function (LiveContext $context, string $ability, string $component, Values $state) use (&$seen): bool {
            $seen[] = [$ability, $component, $state->int('owner')];

            return $context->attribute('role') === 'manager';
        });
        self::assertSame(LiveFailure::Forbidden, $this->failure($this->fields($context, [], 'transfer?to=7'), $context, $authorizer));
        $manager = $this->context(attributes: ['role' => 'manager']);
        self::assertSame(7, $this->submit($this->fields($manager, [], 'transfer?to=7'), $manager, $authorizer)->state->int('owner'));
        self::assertSame([['notes.transfer', 'test.note', 1], ['notes.transfer', 'test.note', 1]], $seen);
        self::assertSame([['transfer', '7']], NoteComponent::$calls, 'the handler never ran when forbidden');
    }

    public function testStateFromAnotherTenantSessionOrExpiredIsRefused(): void
    {
        $alice = $this->context();
        $fields = $this->fields($alice);
        self::assertSame(LiveFailure::ContextMismatch, $this->failure($fields, $this->context('globex')));
        self::assertSame(LiveFailure::StateInvalid, $this->failure($fields, $this->context(binding: 'session:bob')));
        self::assertSame(LiveFailure::StateInvalid, $this->failure(['_gt_live_state' => $fields['_gt_live_state'] . 'x'] + $fields, $alice));
        $this->clock->advance(601);
        self::assertSame(LiveFailure::StateExpired, $this->failure($fields, $alice));
        self::assertSame([], NoteComponent::$calls);
    }

    public function testHandlerReturningValuesReplacesTheWholeState(): void
    {
        $context = $this->context();
        self::assertSame('Novo', $this->submit($this->fields($context, ['edits' => 4], 'replace'), $context)->state->string('title'));
    }
}
