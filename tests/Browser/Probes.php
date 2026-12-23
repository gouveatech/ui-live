<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

/** In-page measurement scripts evaluated through DevTools (never served to users). */
final class Probes
{
    /** Shared helpers: colour parsing, alpha compositing, WCAG contrast and element descriptions. */
    private const HELPERS = <<<'JS'
const gtParse = (value) => {
  const match = String(value).match(/rgba?\(([^)]+)\)/);
  if (!match) return null;
  const parts = match[1].split(/[\s,\/]+/).filter(Boolean).map(Number);
  return { r: parts[0], g: parts[1], b: parts[2], a: parts.length > 3 ? parts[3] : 1 };
};
const gtOver = (top, bottom) => {
  const a = top.a + bottom.a * (1 - top.a);
  if (a === 0) return { r: 0, g: 0, b: 0, a: 0 };
  const mix = (t, b) => (t * top.a + b * bottom.a * (1 - top.a)) / a;
  return { r: mix(top.r, bottom.r), g: mix(top.g, bottom.g), b: mix(top.b, bottom.b), a };
};
const gtLum = (c) => {
  const channel = (v) => { v /= 255; return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
  return 0.2126 * channel(c.r) + 0.7152 * channel(c.g) + 0.0722 * channel(c.b);
};
const gtRatio = (a, b) => { const x = gtLum(a), y = gtLum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
const gtBackground = (element) => {
  const layers = [];
  for (let node = element; node; node = node.parentElement) {
    const bg = gtParse(getComputedStyle(node).backgroundColor);
    if (bg && bg.a > 0) { layers.push(bg); if (bg.a >= 1) break; }
  }
  let result = { r: 255, g: 255, b: 255, a: 1 };
  for (let i = layers.length - 1; i >= 0; i--) result = gtOver(layers[i], result);
  return result;
};
const gtDescribe = (el) => {
  if (!el) return 'null';
  const id = el.id ? '#' + el.id : '';
  const cls = typeof el.className === 'string' && el.className ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '';
  return el.tagName.toLowerCase() + id + cls + ' "' + (el.textContent || '').trim().slice(0, 30) + '"';
};
const gtKey = (el) => el.id || gtDescribe(el) + '@' + Array.prototype.indexOf.call(document.getElementsByTagName('*'), el);
const gtVisible = (el) => {
  if (typeof el.checkVisibility === 'function' && !el.checkVisibility({ visibilityProperty: true, contentVisibilityAuto: true })) return false;
  const box = el.getBoundingClientRect();
  if (box.width <= 1 || box.height <= 1) return false;
  for (let node = el; node; node = node.parentElement) {
    const style = getComputedStyle(node);
    if (style.visibility === 'hidden' || style.display === 'none') return false;
    if (style.clipPath && style.clipPath.includes('inset(50%')) return false;
  }
  return true;
};
const gtFocusRing = (el) => {
  const style = getComputedStyle(el);
  const width = parseFloat(style.outlineWidth) || 0;
  const color = gtParse(style.outlineColor);
  const background = gtBackground(el.parentElement || el);
  return {
    style: style.outlineStyle, width,
    contrast: color ? Math.round(gtRatio(gtOver(color, background), background) * 100) / 100 : 0,
    visible: style.outlineStyle !== 'none' && width >= 2,
  };
};
JS;

    public static function measure(): string
    {
        return self::wrap(<<<'JS'
(() => {
  // Measure settled values: a colour-scheme switch starts CSS transitions (design-system buttons
  // animate their colours), and a slow machine could otherwise sample a value in between.
  // Infinite animations such as the spinner refuse finish(); they carry no colour under test.
  for (const animation of document.getAnimations()) {
    try { animation.finish(); } catch (error) { /* infinite animation */ }
  }
  const root = document.documentElement;
  const viewport = root.clientWidth;
  const offenders = [];
  for (const element of document.body.querySelectorAll('*')) {
    const box = element.getBoundingClientRect();
    if (box.width === 0 || box.right <= viewport + 0.5) continue;
    let clipped = false;
    for (let node = element.parentElement; node && node !== document.body; node = node.parentElement) {
      const overflow = getComputedStyle(node).overflowX;
      if (overflow === 'auto' || overflow === 'scroll' || overflow === 'hidden' || overflow === 'clip') { clipped = true; break; }
    }
    if (!clipped) offenders.push(gtDescribe(element));
  }
  const contrast = [];
  for (const element of document.body.querySelectorAll('*')) {
    const hasText = Array.from(element.childNodes).some((n) => n.nodeType === 3 && n.textContent.trim() !== '');
    if (!hasText || !gtVisible(element)) continue;
    if (element.closest(':disabled, [aria-disabled="true"], option')) continue;
    const style = getComputedStyle(element);
    const fg = gtParse(style.color);
    if (!fg) continue;
    const bg = gtBackground(element);
    const ratio = gtRatio(gtOver(fg, bg), bg);
    const size = parseFloat(style.fontSize);
    const large = size >= 24 || (size >= 18.66 && Number(style.fontWeight) >= 700);
    if (ratio < (large ? 3 : 4.5)) contrast.push(gtDescribe(element) + ' ' + ratio.toFixed(2));
  }
  const boundaries = [];
  const boundaryChecks = [
    ['.gt-input, .gt-select, .gt-textarea', 'borderTopColor', 'borderTopWidth', 'borderTopStyle'],
    ['.gt-ui-check__input', 'borderTopColor', 'borderTopWidth', 'borderTopStyle'],
    ['.gt-button', 'borderTopColor', 'borderTopWidth', 'borderTopStyle'],
    ['.gt-ui-pagination__link', 'borderTopColor', 'borderTopWidth', 'borderTopStyle'],
    ['.gt-ui-tabs[data-gt-enhanced="true"] .gt-ui-tabs__tab[aria-selected="true"]', 'borderBottomColor', 'borderBottomWidth', 'borderBottomStyle'],
  ];
  for (const [selector, colorProperty, widthProperty, styleProperty] of boundaryChecks) {
    for (const control of document.querySelectorAll(selector)) {
      if (control.disabled || control.getAttribute('aria-disabled') === 'true' || !gtVisible(control)) continue;
      const computed = getComputedStyle(control);
      const border = gtParse(computed[colorProperty]);
      const width = parseFloat(computed[widthProperty]) || 0;
      if (!border || width <= 0 || computed[styleProperty] === 'none') continue;
      const outside = gtBackground(control.parentElement);
      const ratio = gtRatio(gtOver(border, outside), outside);
      if (ratio < 3) boundaries.push(gtDescribe(control) + ' ' + ratio.toFixed(2));
    }
  }
  const style = (selector, property) => { const el = document.querySelector(selector); return el ? getComputedStyle(el)[property] : null; };
  const samples = {};
  for (const sample of document.querySelectorAll('[data-tenant-sample]')) {
    const button = sample.querySelector('.gt-button');
    samples[sample.getAttribute('data-tenant-sample')] = button ? getComputedStyle(button).backgroundColor : null;
  }
  return {
    viewport,
    scrollWidth: Math.max(root.scrollWidth, document.body.scrollWidth),
    offenders: offenders.slice(0, 8),
    stylesheets: Array.from(document.styleSheets).filter((sheet) => { try { return sheet.cssRules.length > 0; } catch (e) { return false; } }).length,
    bodyBackground: style('body', 'backgroundColor'),
    bodyColor: style('body', 'color'),
    buttonBackground: style('main .gt-button:not(:disabled):not(.gt-button--secondary)', 'backgroundColor'),
    colorScheme: getComputedStyle(root).colorScheme,
    tenantSamples: samples,
    enhanced: document.querySelectorAll('[data-gt-enhanced="true"]').length,
    tablists: document.querySelectorAll('[role="tablist"]').length,
    dialogJs: root.hasAttribute('data-gt-dialog-js'),
    hiddenPanels: document.querySelectorAll('.gt-ui-tabs__panel[hidden]').length,
    panels: document.querySelectorAll('.gt-ui-tabs__panel').length,
    contrast: contrast.slice(0, 10),
    contrastChecked: true,
    boundaries,
    textSpacing: (() => {
      const paragraph = document.querySelector('main p');
      if (!paragraph) return null;
      const computed = getComputedStyle(paragraph);
      const size = parseFloat(computed.fontSize);
      return {
        fontSize: size,
        lineHeight: parseFloat(computed.lineHeight),
        letterSpacing: parseFloat(computed.letterSpacing),
        wordSpacing: parseFloat(computed.wordSpacing),
        paragraphSpacing: parseFloat(computed.marginBlockEnd),
      };
    })(),
    spinnerAnimation: style('.gt-ui-spinner', 'animationName'),
  };
})()
JS);
    }

    public static function active(): string
    {
        return self::wrap(<<<'JS'
(() => {
  const el = document.activeElement;
  const dialog = document.querySelector('dialog[open]');
  return {
    description: gtDescribe(el),
    tag: el ? el.tagName.toLowerCase() : '',
    key: el && el !== document.body ? gtKey(el) : 'body',
    ring: el && el !== document.body ? gtFocusRing(el) : null,
    visible: el && el !== document.body ? gtVisible(el) : false,
    insideDialog: !!(dialog && dialog.contains(el)),
    behindModal: !!(dialog && el && el !== document.body && !dialog.contains(el)),
    modalOpen: !!(dialog && dialog.matches(':modal')),
    hash: location.hash,
  };
})()
JS);
    }

    /** Expected keyboard stops: native focusables that are visible, enabled and reachable. */
    public static function tabStops(): string
    {
        return self::wrap(<<<'JS'
(() => {
  const seenRadio = new Set();
  const stops = [];
  for (const el of document.querySelectorAll('a[href], button, input, select, textarea, summary, [tabindex]')) {
    if (el.disabled || el.getAttribute('tabindex') === '-1' || el.closest('[inert]')) continue;
    if (el.closest('dialog:not([open])')) continue;
    if (!gtVisible(el) && !el.classList.contains('gt-skip-link')) continue;
    if (el.type === 'radio') { if (seenRadio.has(el.name)) continue; seenRadio.add(el.name); }
    stops.push(gtKey(el));
  }
  return stops;
})()
JS);
    }

    /** Helpers are declared inside a function so repeated evaluations never redeclare globals. */
    private static function wrap(string $body): string
    {
        return "(() => {\n" . self::HELPERS . "\nreturn " . trim($body) . ";\n})()";
    }

    public static function focus(string $selector): string
    {
        return '(() => { const el = document.querySelector(' . json_encode($selector, JSON_THROW_ON_ERROR) . '); if (!el) return false; el.focus(); return document.activeElement === el; })()';
    }
}
