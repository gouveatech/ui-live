<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Security;

use GouveaTech\Security\Clock\ClockInterface;
use GouveaTech\Security\Clock\SystemClock;
use GouveaTech\Security\Crypto\Base64Url;
use GouveaTech\Security\Crypto\Hmac;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;
use InvalidArgumentException;
use JsonException;

/**
 * Seals a component state into a signed, NOT encrypted token, and opens it again only after proving it intact.
 *
 * Token: "v1.<key id>.<base64url(JSON claims)>.<base64url(HMAC-SHA256)>". The claims are the component name,
 * the application, the tenant, the issue and expiry times and the state values. The MAC covers a domain
 * separator, the key id, the encoded claims and the context binding (session or identity), which itself never
 * appears in the token. Opening verifies, in order: size, format, version, key, signature (constant time),
 * claims structure, expiry, component, application, tenant and finally every value against the schema.
 *
 * Guarantees: integrity and binding. Not guarantees: confidentiality (anyone holding the page reads the
 * claims; never put secrets in state), authorization (checked per action) and replay prevention (a token stays
 * valid until it expires for the same binding; actions must be safe to repeat or guarded by server state).
 */
final class StateCodec
{
    public const VERSION = 'v1';
    public const DEFAULT_TTL_SECONDS = 3600;
    public const MAX_TTL_SECONDS = 86400;
    public const MAX_TOKEN_BYTES = 4096;
    public const CLOCK_SKEW_SECONDS = 60;

    private const ALGORITHM = 'sha256';
    private const DOMAIN = 'gouveatech/ui-live:state:v1';
    private const TOKEN_PATTERN = '/\Av1\.([A-Za-z0-9_-]{1,32})\.([A-Za-z0-9_-]{1,4000})\.([A-Za-z0-9_-]{43})\z/D';
    private const CLAIMS = ['c', 'a', 't', 'iat', 'exp', 'd'];

    private readonly ClockInterface $clock;

    public function __construct(
        private readonly StateKeyring $keys,
        ?ClockInterface $clock = null,
        private readonly int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
    ) {
        if ($ttlSeconds < 1 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw new InvalidDefinitionException('The state TTL must be between 1 second and 24 hours.');
        }
        $this->clock = $clock ?? new SystemClock();
    }

    public function ttlSeconds(): int
    {
        return $this->ttlSeconds;
    }

    /** @throws InvalidDefinitionException when the sealed state would exceed MAX_TOKEN_BYTES */
    public function seal(string $component, Values $state, LiveContext $context): string
    {
        $now = $this->clock->now();
        try {
            $json = json_encode([
                'c' => $component,
                'a' => $context->application,
                't' => $context->tenant,
                'iat' => $now,
                'exp' => $now + $this->ttlSeconds,
                'd' => (object) $state->toArray(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new InvalidDefinitionException('The live state cannot be encoded as JSON.', 0, $exception);
        }
        $key = $this->keys->active();
        $payload = Base64Url::encode($json);
        $token = self::VERSION . '.' . $key->id . '.' . $payload . '.' . Hmac::sign(self::ALGORITHM, self::message($key->id, $payload, $context), $key->secret());
        if (strlen($token) > self::MAX_TOKEN_BYTES) {
            throw new InvalidDefinitionException('The sealed live state exceeds 4096 bytes; keep state small and load data on the server.');
        }

        return $token;
    }

    /** @throws StateRejectedException */
    public function open(string $token, string $component, StateSchema $schema, LiveContext $context): Values
    {
        if (strlen($token) > self::MAX_TOKEN_BYTES) {
            throw new StateRejectedException(StateRejection::Oversized);
        }
        if (preg_match(self::TOKEN_PATTERN, $token, $parts) !== 1) {
            throw new StateRejectedException(preg_match('/\Av[0-9]{1,3}\./', $token) === 1 && !str_starts_with($token, self::VERSION . '.') ? StateRejection::Version : StateRejection::Malformed);
        }
        [, $keyId, $payload, $mac] = $parts;
        $key = $this->keys->find($keyId) ?? throw new StateRejectedException(StateRejection::UnknownKey);
        if (!Hmac::verify(self::ALGORITHM, self::message($keyId, $payload, $context), $mac, $key->secret())) {
            throw new StateRejectedException(StateRejection::Signature);
        }

        $claims = self::decode($payload);
        $now = $this->clock->now();
        $issued = $claims['iat'];
        $expires = $claims['exp'];
        if (!is_int($issued) || !is_int($expires) || $issued > $now + self::CLOCK_SKEW_SECONDS || $expires <= $issued || $expires - $issued > self::MAX_TTL_SECONDS) {
            throw new StateRejectedException(StateRejection::Malformed);
        }
        if ($now >= $expires) {
            throw new StateRejectedException(StateRejection::Expired);
        }
        if ($claims['c'] !== $component) {
            throw new StateRejectedException(StateRejection::Component);
        }
        if ($claims['a'] !== $context->application) {
            throw new StateRejectedException(StateRejection::Application);
        }
        if ($claims['t'] !== $context->tenant) {
            throw new StateRejectedException(StateRejection::Tenant);
        }
        $data = $claims['d'];
        if (!is_array($data)) {
            throw new StateRejectedException(StateRejection::Malformed);
        }
        try {
            return Values::of($schema, $data, true);
        } catch (InvalidStateException) {
            throw new StateRejectedException(StateRejection::Schema);
        }
    }

    private static function message(string $keyId, string $payload, LiveContext $context): string
    {
        return self::DOMAIN . "\n" . $keyId . "\n" . $payload . "\n" . $context->binding();
    }

    /** @return array{c: mixed, a: mixed, t: mixed, iat: mixed, exp: mixed, d: mixed} */
    private static function decode(string $payload): array
    {
        try {
            $claims = json_decode(Base64Url::decode($payload), true, 16, JSON_THROW_ON_ERROR);
        } catch (InvalidArgumentException | JsonException) {
            throw new StateRejectedException(StateRejection::Malformed);
        }
        if (!is_array($claims) || count($claims) !== count(self::CLAIMS) || array_diff(self::CLAIMS, array_keys($claims)) !== []) {
            throw new StateRejectedException(StateRejection::Malformed);
        }

        return ['c' => $claims['c'], 'a' => $claims['a'], 't' => $claims['t'], 'iat' => $claims['iat'], 'exp' => $claims['exp'], 'd' => $claims['d']];
    }
}
