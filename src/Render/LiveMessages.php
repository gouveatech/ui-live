<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Render;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Http\LiveFailure;

/**
 * User-facing texts of loading and error states, rendered into data attributes and status regions so the
 * runtime never hard-codes a language. Built-in locales: pt-BR (default) and en-US. errorLabel and warningLabel
 * are the visually hidden prefixes screen readers announce before a failure alert, in the page's language.
 */
final class LiveMessages
{
    private const BUILT_IN = [
        'pt-BR' => [
            'loading' => 'Carregando…',
            'error' => 'Não foi possível atualizar este conteúdo.',
            'retry' => 'Tentar novamente',
            'expired' => 'Esta tela expirou. Recarregue a página para continuar.',
            'forbidden' => 'Você não tem permissão para esta ação.',
            'invalid' => 'Revise os dados informados.',
            'update' => 'Atualizar',
            'errorLabel' => 'Erro:',
            'warningLabel' => 'Atenção:',
        ],
        'en-US' => [
            'loading' => 'Loading…',
            'error' => 'This content could not be updated.',
            'retry' => 'Try again',
            'expired' => 'This screen has expired. Reload the page to continue.',
            'forbidden' => 'You are not allowed to perform this action.',
            'invalid' => 'Please review the information you entered.',
            'update' => 'Update',
            'errorLabel' => 'Error:',
            'warningLabel' => 'Warning:',
        ],
    ];

    /** @param array<string, string> $texts */
    public function __construct(private readonly array $texts)
    {
        foreach (array_keys(self::BUILT_IN['en-US']) as $key) {
            $text = $texts[$key] ?? null;
            if (!is_string($text) || $text === '' || strlen($text) > 300) {
                throw new InvalidDefinitionException(sprintf('Live message "%s" must be a non-empty string of at most 300 bytes.', $key));
            }
        }
    }

    public static function forLocale(string $locale): self
    {
        return new self(self::BUILT_IN[$locale] ?? self::BUILT_IN[str_starts_with(strtolower($locale), 'en') ? 'en-US' : 'pt-BR']);
    }

    public function get(string $key): string
    {
        return $this->texts[$key] ?? throw new InvalidDefinitionException('Unknown live message key.');
    }

    /** The visually hidden prefix of the alert that reports $failure: the warning label for invalid input. */
    public function toneLabelForFailure(LiveFailure $failure): string
    {
        return $this->get(self::failureTone($failure) === 'warning' ? 'warningLabel' : 'errorLabel');
    }

    /** @return 'warning'|'danger' */
    public static function failureTone(LiveFailure $failure): string
    {
        return $failure === LiveFailure::InvalidInput ? 'warning' : 'danger';
    }

    public function forFailure(LiveFailure $failure): string
    {
        return match ($failure) {
            LiveFailure::StateExpired => $this->get('expired'),
            LiveFailure::Forbidden => $this->get('forbidden'),
            LiveFailure::InvalidInput, LiveFailure::MassAssignment => $this->get('invalid'),
            default => $this->get('error'),
        };
    }
}
