<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Minify\Exception\SyntaxException;
use GouveaTech\Minify\Js\Lexer;

/**
 * Static audit of an ES module, without Node.js: the gouveatech/minify lexer tokenizes the source (unbalanced
 * brackets, unterminated strings, templates or regular expressions fail), and the token stream is searched for
 * the APIs the runtime must never use. Comments and string contents never count as code.
 */
final class ModuleAudit
{
    /** Identifiers that are never allowed as code. */
    private const FORBIDDEN_IDENTIFIERS = [
        'eval' => 'eval()',
        'Function' => 'the Function constructor',
        'innerHTML' => 'innerHTML',
        'outerHTML' => 'outerHTML',
        'insertAdjacentHTML' => 'insertAdjacentHTML',
        'createContextualFragment' => 'Range.createContextualFragment',
        'setHTMLUnsafe' => 'setHTMLUnsafe',
        'srcdoc' => 'srcdoc',
        'importScripts' => 'importScripts',
    ];

    /**
     * @return array{exports: list<string>, imports: list<string>, problems: list<string>, tokens: int}
     */
    public static function audit(string $source): array
    {
        try {
            $tokens = (new Lexer())->tokenize($source);
        } catch (SyntaxException $exception) {
            return ['exports' => [], 'imports' => [], 'problems' => ['syntax: ' . $exception->getMessage()], 'tokens' => 0];
        }
        $problems = [];
        $exports = [];
        $imports = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            [$type, $value] = $tokens[$i];
            if ($type !== Lexer::IDENT) {
                continue;
            }
            $previous = $i > 0 ? $tokens[$i - 1][1] : '';
            $next = $i + 1 < $count ? $tokens[$i + 1][1] : '';
            if (isset(self::FORBIDDEN_IDENTIFIERS[$value])) {
                $problems[] = 'forbidden: ' . self::FORBIDDEN_IDENTIFIERS[$value];
            }
            if (($value === 'write' || $value === 'writeln') && $previous === '.' && $i > 1 && $tokens[$i - 2][1] === 'document') {
                $problems[] = 'forbidden: document.' . $value;
            }
            if ($value === 'import' && $previous !== '.') {
                if ($next === '(') {
                    $problems[] = 'forbidden: dynamic import()';
                } else {
                    $specifier = self::nextString($tokens, $i);
                    if ($specifier !== null) {
                        $imports[] = $specifier;
                    }
                }
            }
            if (($value === 'setTimeout' || $value === 'setInterval') && $next === '(' && $i + 2 < $count
                && in_array($tokens[$i + 2][0], [Lexer::STR, Lexer::TPL, Lexer::TPL_HEAD], true)) {
                $problems[] = 'forbidden: ' . $value . ' with a string';
            }
            if ($value === 'export' && $previous !== '.') {
                $j = $i + 1;
                while ($j < $count && in_array($tokens[$j][1], ['async', 'function', 'class', 'const', 'let', '*'], true)) {
                    $j++;
                }
                if ($j < $count && $tokens[$j][0] === Lexer::IDENT && $j > $i + 1) {
                    $exports[] = $tokens[$j][1];
                }
            }
        }
        sort($exports);

        return ['exports' => $exports, 'imports' => $imports, 'problems' => array_values(array_unique($problems)), 'tokens' => $count];
    }

    /**
     * The module specifier of an import statement: the first string token before the statement ends.
     *
     * @param list<array{0:int,1:string,2:int,3:bool,4:bool,5:list<string>}> $tokens
     */
    private static function nextString(array $tokens, int $from): ?string
    {
        for ($k = $from + 1, $count = count($tokens); $k < $count; $k++) {
            if ($tokens[$k][0] === Lexer::STR) {
                return substr($tokens[$k][1], 1, -1);
            }
            if ($tokens[$k][1] === ';' || $tokens[$k][0] === Lexer::EOF) {
                return null;
            }
        }

        return null;
    }
}
