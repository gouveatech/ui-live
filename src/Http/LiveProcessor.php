<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

use GouveaTech\UiLive\Authorization\DenyAllAuthorizer;
use GouveaTech\UiLive\Authorization\LiveAuthorizerInterface;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateRejectedException;
use GouveaTech\UiLive\State\Values;

/**
 * Applies one parsed submission to a registered component, in a fixed order:
 * 1. the component must be registered; 2. the signed state must open for this context (integrity, expiry,
 * component, application, tenant, binding, schema); 3. submitted fields may only update writable properties
 * (anything else is mass assignment) and are converted and validated; 4. "$refresh" stops here; otherwise the
 * action must be registered by the component; 5. its arguments are validated; 6. protected actions are
 * authorized on every call; 7. the handler runs; 8. its result is validated as a complete state.
 */
final class LiveProcessor
{
    private readonly LiveAuthorizerInterface $authorizer;

    public function __construct(
        private readonly LiveRegistry $registry,
        private readonly StateCodec $codec,
        ?LiveAuthorizerInterface $authorizer = null,
    ) {
        $this->authorizer = $authorizer ?? new DenyAllAuthorizer();
    }

    public function registry(): LiveRegistry
    {
        return $this->registry;
    }

    /** @throws LiveRequestException */
    public function process(LiveSubmission $submission, LiveContext $context): LiveResult
    {
        if (!$this->registry->has($submission->component)) {
            throw new LiveRequestException(LiveFailure::UnknownComponent);
        }
        $component = $this->registry->get($submission->component);
        $schema = $component->schema();
        try {
            $state = $this->codec->open($submission->state, $component->name(), $schema, $context);
        } catch (StateRejectedException $rejected) {
            throw new LiveRequestException($rejected->reason->failure());
        }

        $changes = [];
        foreach ($submission->updates as $name => $raw) {
            if (!$schema->has($name) || !$schema->get($name)->writable) {
                throw new LiveRequestException(LiveFailure::MassAssignment);
            }
            try {
                $changes[$name] = $schema->get($name)->fromInput($raw);
            } catch (InvalidStateException) {
                throw new LiveRequestException(LiveFailure::InvalidInput);
            }
        }
        if ($changes !== []) {
            try {
                $state = $state->with($changes);
            } catch (InvalidStateException) {
                throw new LiveRequestException(LiveFailure::InvalidInput);
            }
        }
        if ($submission->action === LiveRenderer::REFRESH) {
            return new LiveResult($component, $submission->id, $state, LiveRenderer::REFRESH);
        }

        $action = $component->actions()->find($submission->action) ?? throw new LiveRequestException(LiveFailure::UnknownAction);
        $converted = [];
        foreach ($submission->arguments as $name => $raw) {
            if (!$action->arguments->has($name)) {
                throw new LiveRequestException(LiveFailure::InvalidInput);
            }
            try {
                $converted[$name] = $action->arguments->get($name)->fromInput($raw);
            } catch (InvalidStateException) {
                throw new LiveRequestException(LiveFailure::InvalidInput);
            }
        }
        try {
            $arguments = Values::of($action->arguments, $converted);
        } catch (InvalidStateException) {
            throw new LiveRequestException(LiveFailure::InvalidInput);
        }

        if (!$action->isPublic) {
            $ability = $action->ability ?? throw new InvalidDefinitionException('Protected action without an ability.');
            if (!$this->authorizer->allows($context, $ability, $component->name(), $state)) {
                throw new LiveRequestException(LiveFailure::Forbidden);
            }
        }

        try {
            $outcome = ($action->handler())($state, $arguments, $context);
            if ($outcome instanceof Values) {
                $next = Values::of($schema, $outcome->toArray(), true);
            } elseif (is_array($outcome)) {
                $next = $state->with($outcome);
            } else {
                throw new InvalidDefinitionException(sprintf('Action "%s" must return Values or an array of changes.', $action->name));
            }
        } catch (InvalidStateException) {
            // A handler signals a user error (e.g. a limit) by producing or throwing an invalid value.
            throw new LiveRequestException(LiveFailure::InvalidInput);
        }

        return new LiveResult($component, $submission->id, $next, $action->name);
    }
}
