<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Http;

use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Http\LiveRequestLimits;
use GouveaTech\UiLive\Http\LiveSubmission;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LiveSubmissionTest extends TestCase
{
    private const BASE = '_gt_live=test.note&_gt_live_id=note&_gt_live_state=v1.k.p.m&_token=t';

    public function testParsesReservedFieldsActionArgumentsAndUpdates(): void
    {
        $submission = LiveSubmission::parse(self::BASE . '&_gt_live_action=tag%3Fname%3Durgente%26n%3D2&title=Ol%C3%A1+mundo', new LiveRequestLimits());
        self::assertSame('test.note', $submission->component);
        self::assertSame('note', $submission->id);
        self::assertSame('tag', $submission->action);
        self::assertSame(['name' => 'urgente', 'n' => '2'], $submission->arguments);
        self::assertSame(['title' => 'Olá mundo'], $submission->updates);
        self::assertSame('t', $submission->csrfToken);
        self::assertSame('$refresh', LiveSubmission::parse(self::BASE, new LiveRequestLimits())->action, 'Enter in a field refreshes');
    }

    /** @return iterable<string, array{string, LiveFailure}> */
    public static function malformedBodies(): iterable
    {
        yield 'empty' => ['', LiveFailure::Malformed];
        yield 'missing state' => ['_gt_live=test.note&_gt_live_id=note', LiveFailure::Malformed];
        yield 'bad component name' => ['_gt_live=Test&_gt_live_id=note&_gt_live_state=x', LiveFailure::Malformed];
        yield 'bad id' => ['_gt_live=test.note&_gt_live_id=1note&_gt_live_state=x', LiveFailure::Malformed];
        yield 'php array syntax' => [self::BASE . '&title[]=a', LiveFailure::Malformed];
        yield 'nested array syntax' => [self::BASE . '&meta%5Bsource%5D=a', LiveFailure::Malformed];
        yield 'duplicate field' => [self::BASE . '&title=a&title=b', LiveFailure::Malformed];
        yield 'duplicate reserved field' => [self::BASE . '&_gt_live=test.other', LiveFailure::Malformed];
        yield 'unknown reserved field' => [self::BASE . '&_gt_live_extra=1', LiveFailure::Malformed];
        yield 'invalid utf-8' => [self::BASE . '&title=%C3%28', LiveFailure::Malformed];
        yield 'method name action' => [self::BASE . '&_gt_live_action=__construct', LiveFailure::UnknownAction];
        yield 'namespaced action' => [self::BASE . '&_gt_live_action=App%5CKernel%3A%3Areset', LiveFailure::UnknownAction];
        yield 'duplicate argument' => [self::BASE . '&_gt_live_action=tag%3Fname%3Da%26name%3Db', LiveFailure::Malformed];
        yield 'bad argument name' => [self::BASE . '&_gt_live_action=tag%3F_x%3D1', LiveFailure::Malformed];
        yield 'argument without value' => [self::BASE . '&_gt_live_action=tag%3Fname', LiveFailure::Malformed];
    }

    #[DataProvider('malformedBodies')]
    public function testRefusesMalformedPayloads(string $body, LiveFailure $failure): void
    {
        try {
            LiveSubmission::parse($body, new LiveRequestLimits());
            self::fail('The payload was accepted.');
        } catch (LiveRequestException $refused) {
            self::assertSame($failure, $refused->failure);
        }
    }

    public function testEnforcesPayloadLimits(): void
    {
        $small = new LiveRequestLimits(2048, 6, 32, 4096, 2);
        $default = new LiveRequestLimits();
        foreach ([
            [self::BASE . '&title=' . str_repeat('a', 3000), $small],
            [self::BASE . '&title=' . str_repeat('a', 8193), $default],
            [self::BASE . '&' . str_repeat('n', 33) . '=1', $small],
            [self::BASE . '&a=1&b=2&c=3', $small],
            [self::BASE . '&_gt_live_action=tag%3Fa%3D1%26b%3D2%26c%3D3', $small],
        ] as [$body, $limits]) {
            try {
                LiveSubmission::parse($body, $limits);
                self::fail('An oversized payload was accepted.');
            } catch (LiveRequestException $refused) {
                self::assertSame(LiveFailure::PayloadTooLarge, $refused->failure);
            }
        }
    }
}
