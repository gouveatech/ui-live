/*! GouveaTech UI Live 0.1.0 | MIT | ui-live.mjs
 * PHP-first reactivity: HTML frames (data-gt-frame), declarative controllers (data-gt-controller) and live
 * components (data-gt-live) on server-rendered HTML. Same-origin fetch only, no eval/new Function, no inline
 * code, no innerHTML: responses are parsed with DOMParser, cleaned of active content and morphed into place,
 * keeping focus, selection, typed values, element identity, controllers and data-gt-persist regions.
 */
const VERSION = '0.1.0';
const ID = /^[A-Za-z][A-Za-z0-9_-]{0,63}$/;
const NAME = /^[a-z][a-z0-9-]{0,63}$/;
const METHOD = /^[a-zA-Z][A-Za-z0-9]{0,63}$/;
const URL_ATTRS = ['href', 'src', 'action', 'formaction', 'xlink:href', 'poster', 'data', 'cite', 'ping', 'background'];
const DROP = 'script,style,base,meta,link,object,embed,frame,frameset,iframe,noscript,template[shadowrootmode]';
const RESERVED = new Set(['constructor', 'connect', 'disconnect', 'listen', 'dispatch', 'target', 'targets']);
const FRAME_SEL = '[data-gt-frame]';

let running = null;
const registry = new Map();
const instances = new WeakMap();
const frameStates = new Map();
const liveStates = new WeakMap();
const activeLiveStates = new Set();
const dirty = new Set();
let announcer = null;
let autoStart = null;

/* ------------------------------------------------------------------ helpers */

const sameOrigin = (url) => url.origin === location.origin && (url.protocol === 'http:' || url.protocol === 'https:');
const toUrl = (value) => { try { return new URL(value, document.baseURI); } catch { return null; } };
const attr = (el, name, fallback) => el.getAttribute(name) || fallback;

function announce(text, assertive) {
  if (!announcer || !announcer.isConnected) {
    announcer = document.createElement('div');
    announcer.className = 'gt-visually-hidden';
    announcer.setAttribute('data-gt-live-announcer', '');
    document.body.append(announcer);
  }
  announcer.setAttribute('role', assertive ? 'alert' : 'status');
  announcer.setAttribute('aria-live', assertive ? 'assertive' : 'polite');
  announcer.textContent = '';
  requestAnimationFrame(() => { announcer.textContent = text; });
}

/** Remove everything that could run code or change the document's base from an untrusted fragment. */
export function sanitize(root) {
  for (const el of root.querySelectorAll(DROP)) el.remove();
  for (const el of [root, ...root.querySelectorAll('*')]) {
    for (const { name, value } of Array.from(el.attributes)) {
      const lower = name.toLowerCase();
      if (lower.startsWith('on') || lower === 'srcdoc' || lower === 'formtarget' || lower === 'srcset' || lower === 'style') {
        el.removeAttribute(name);
      } else if (URL_ATTRS.includes(lower)) {
        const scheme = value.replace(/[\u0000-\u0020\u007f]/g, '').toLowerCase();
        const image = lower === 'src' && el.localName === 'img' && scheme.startsWith('data:image/') && !scheme.startsWith('data:image/svg');
        if (/^(javascript|vbscript):/.test(scheme) || (scheme.startsWith('data:') && !image)) el.removeAttribute(name);
      }
    }
  }
  return root;
}

function parse(html) {
  return new DOMParser().parseFromString(html, 'text/html');
}

/* ------------------------------------------------------------------ morph */

const keyOf = (node) => node.nodeType === 1 ? (node.id || node.getAttribute('data-gt-key') || '') : '';
const sameKind = (a, b) => a.nodeType === b.nodeType && (a.nodeType !== 1 || a.localName === b.localName);

function syncAttributes(from, to) {
  for (const { name } of Array.from(from.attributes)) if (!to.hasAttribute(name)) from.removeAttribute(name);
  for (const { name, value } of Array.from(to.attributes)) if (from.getAttribute(name) !== value) from.setAttribute(name, value);
}

function syncControl(from, to) {
  const keep = from === document.activeElement || from.hasAttribute('data-gt-preserve-value');
  if (from.localName === 'input') {
    if (from.type === 'checkbox' || from.type === 'radio') {
      if (!keep) from.checked = to.hasAttribute('checked');
    } else if (from.type !== 'file' && !keep) {
      from.value = to.getAttribute('value') ?? '';
    }
  } else if (from.localName === 'textarea' && !keep) {
    from.value = to.textContent;
  }
}

function morphNode(from, to) {
  if (from.nodeType !== 1) {
    if (from.nodeValue !== to.nodeValue) from.nodeValue = to.nodeValue;
    return;
  }
  if (from.hasAttribute('data-gt-persist')) return;
  const focused = from === document.activeElement;
  const selection = focused && typeof from.selectionStart === 'number' ? [from.selectionStart, from.selectionEnd] : null;
  syncAttributes(from, to);
  if (from.localName !== 'textarea') morphChildren(from, to);
  syncControl(from, to);
  if (from.localName === 'select' && from !== document.activeElement) {
    for (const option of from.options) option.selected = option.hasAttribute('selected');
  }
  if (selection && from.value !== undefined) {
    try { from.setSelectionRange(selection[0], selection[1]); } catch { /* not a text control */ }
  }
}

function morphChildren(from, to) {
  const keyed = new Map();
  for (const child of from.childNodes) {
    const key = keyOf(child);
    if (key) keyed.set(key, child);
  }
  let cursor = from.firstChild;
  for (const next of Array.from(to.childNodes)) {
    const key = keyOf(next);
    let match = key ? keyed.get(key) : null;
    if (match && !sameKind(match, next)) match = null;
    if (!match && !key && cursor && sameKind(cursor, next) && !keyOf(cursor)) match = cursor;
    if (match) {
      if (key) keyed.delete(key);
      if (match !== cursor) from.insertBefore(match, cursor);
      morphNode(match, next);
      cursor = match.nextSibling;
    } else {
      from.insertBefore(document.importNode(next, true), cursor);
    }
  }
  while (cursor) {
    const next = cursor.nextSibling;
    if (!(cursor.nodeType === 1 && cursor.hasAttribute('data-gt-persist'))) cursor.remove();
    cursor = next;
  }
}

/** Morph an element in place into the shape of another (both elements must be the same kind). */
export function morph(target, source) {
  const hadFocus = target.contains(document.activeElement);
  morphNode(target, source);
  if (hadFocus && !target.contains(document.activeElement)) {
    (target.hasAttribute('tabindex') ? target : target.querySelector('h1,h2,h3,[tabindex="-1"]') || target).focus({ preventScroll: true });
  }
}

/* ------------------------------------------------------------------ requests */

function busy(el, on, label) {
  if (on) {
    el.setAttribute('aria-busy', 'true');
    el.setAttribute('data-gt-state', 'loading');
    return setTimeout(() => { if (el.getAttribute('data-gt-state') === 'loading') announce(label, false); }, 400);
  }
  el.removeAttribute('aria-busy');
  if (el.getAttribute('data-gt-state') === 'loading') el.removeAttribute('data-gt-state');
  return 0;
}

function showError(container, region, text, retryUrl, retryLabel) {
  container.setAttribute('data-gt-state', 'error');
  const box = document.createElement('div');
  box.className = 'gt-alert gt-alert--danger gt-ui-alert gt-live-error';
  box.setAttribute('role', 'alert');
  box.setAttribute('data-gt-live-error', '');
  const p = document.createElement('p');
  p.className = 'gt-ui-alert__message';
  p.textContent = text;
  box.append(p);
  if (retryUrl) {
    const a = document.createElement('a');
    a.href = retryUrl;
    a.textContent = retryLabel;
    box.append(a);
  }
  for (const old of region.querySelectorAll(':scope > [data-gt-live-error]')) old.remove();
  region.prepend(box);
}

function clearError(container, region) {
  for (const old of region.querySelectorAll(':scope > [data-gt-live-error]')) old.remove();
  if (container.getAttribute('data-gt-state') === 'error') container.removeAttribute('data-gt-state');
}

async function request(url, { method = 'GET', body = null, headers = {}, signal }) {
  const response = await fetch(url, {
    method,
    body,
    headers: { Accept: 'text/html, application/xhtml+xml', 'X-Requested-With': 'gt-ui-live', ...headers },
    credentials: 'same-origin',
    mode: 'same-origin',
    redirect: 'follow',
    cache: 'no-store',
    signal,
  });
  const final = toUrl(response.url || url);
  if (!final || !sameOrigin(final)) throw new Error('cross-origin response');
  return response;
}

/* ------------------------------------------------------------------ frames */

function frameState(id) {
  let state = frameStates.get(id);
  if (!state) frameStates.set(id, state = { token: 0, controller: null, timer: 0 });
  return state;
}

/** Cancel the request in flight for a frame (the frame keeps its current content). */
export function cancel(id) {
  const state = frameStates.get(id);
  if (!state || !state.controller) return false;
  state.controller.abort();
  return true;
}

/**
 * Load a URL into a frame. history: 'advance' pushes the final URL, 'replace' replaces it, null keeps it.
 * Older requests for the same frame are aborted and their late answers ignored.
 */
export async function visit(href, { frame, method = 'GET', body = null, history: mode = null, focus = false } = {}) {
  const el = document.getElementById(frame);
  const url = toUrl(href);
  if (!el || !el.matches(FRAME_SEL) || !url || !sameOrigin(url)) return false;
  const state = frameState(frame);
  if (state.controller) state.controller.abort();
  const controller = new AbortController();
  const token = ++state.token;
  state.controller = controller;
  clearTimeout(state.timer);
  state.timer = busy(el, true, attr(el, 'data-gt-loading-label', 'Loading…'));
  el.dispatchEvent(new CustomEvent('gt:frame-start', { bubbles: true, detail: { url: url.href } }));
  try {
    const response = await request(url.href, { method, body, headers: { 'X-GT-Frame': frame }, signal: controller.signal });
    const visitTo = response.headers.get('X-GT-Visit');
    if (visitTo) {
      const target = toUrl(visitTo);
      if (target && sameOrigin(target) && token === state.token) location.assign(target.href);
      return false;
    }
    const type = response.headers.get('Content-Type') || '';
    const html = type.includes('text/html') ? await response.text() : '';
    if (token !== state.token) return false;
    const next = html ? sanitize(parse(html).body).querySelector(`[data-gt-frame="${CSS.escape(frame)}"]`) : null;
    if (!next || response.status >= 500) {
      if (method === 'GET' && response.ok && !next) {
        location.assign(response.url || url.href);
        return false;
      }
      throw new Error('frame missing');
    }
    clearError(el, el);
    morph(el, next);
    const final = toUrl(response.url) || url;
    if (mode === 'advance' && final.href !== location.href) {
      history.pushState({ gtFrame: frame, url: final.href }, '', final.href);
      dirty.add(frame);
    } else if (mode === 'replace') {
      history.replaceState({ gtFrame: frame, url: final.href }, '', final.href);
    }
    if (focus) el.focus({ preventScroll: true });
    el.dispatchEvent(new CustomEvent('gt:frame-load', { bubbles: true, detail: { url: final.href, status: response.status } }));
    return true;
  } catch (error) {
    if (error && error.name === 'AbortError') return false;
    if (token === state.token) {
      showError(el, el, attr(el, 'data-gt-error-label', 'This content could not be updated.'), method === 'GET' ? url.href : null, attr(el, 'data-gt-retry-label', 'Try again'));
      announce(attr(el, 'data-gt-error-label', 'This content could not be updated.'), true);
      el.dispatchEvent(new CustomEvent('gt:frame-error', { bubbles: true }));
    }
    return false;
  } finally {
    if (token === state.token) {
      clearTimeout(state.timer);
      busy(el, false);
      state.controller = null;
    }
  }
}

/** The frame a link or form drives: the nearest data-gt-frame-target (on it or an ancestor) or enclosing frame. */
function frameFor(el) {
  const owner = el.closest('[data-gt-frame-target],[data-gt-frame]');
  if (!owner) return null;
  if (!owner.hasAttribute('data-gt-frame-target')) return owner;
  const explicit = owner.getAttribute('data-gt-frame-target');
  if (explicit === '_top') return null;
  if (explicit && ID.test(explicit)) {
    const target = document.getElementById(explicit);
    return target && target.matches(FRAME_SEL) ? target : null;
  }
  return null; // an invalid target never redirects the request elsewhere: the browser handles it natively
}

function onClick(event) {
  const cancelButton = event.target instanceof Element ? event.target.closest('[data-gt-frame-cancel]') : null;
  if (cancelButton) {
    if (cancel(cancelButton.getAttribute('data-gt-frame-cancel'))) event.preventDefault();
    return;
  }
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
  if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
  const frame = frameFor(link);
  const url = toUrl(link.href);
  if (!frame || !url || !sameOrigin(url) || (url.hash && url.pathname === location.pathname && url.search === location.search)) return;
  event.preventDefault();
  visit(url.href, { frame: frame.id, history: frame.getAttribute('data-gt-history') });
}

function formBody(form, submitter) {
  let data;
  try { data = new FormData(form, submitter || undefined); } catch { data = new FormData(form); if (submitter && submitter.name) data.append(submitter.name, submitter.value); }
  const params = new URLSearchParams();
  for (const [key, value] of data) {
    if (typeof value !== 'string') return null; // files: let the browser submit natively
    params.append(key, value);
  }
  return params;
}

function onSubmit(event) {
  if (event.defaultPrevented) return;
  const form = event.target;
  if (!(form instanceof HTMLFormElement)) return;
  const submitter = event.submitter || null;
  if (form.hasAttribute('data-gt-live-form')) {
    const root = form.closest('[data-gt-live]');
    if (root && ID.test(root.id)) {
      const params = formBody(form, submitter);
      if (!params) return; // file forms keep the browser's native multipart submission
      event.preventDefault();
      liveSubmit(root, form, submitter, params);
    }
    return;
  }
  const frame = frameFor(form);
  if (!frame) return;
  const method = ((submitter && submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'get').toUpperCase();
  const action = toUrl((submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href);
  if (!action || !sameOrigin(action) || (method !== 'GET' && method !== 'POST') || (form.target && form.target !== '_self')) return;
  const params = formBody(form, submitter);
  if (!params) return;
  event.preventDefault();
  const history = frame.getAttribute('data-gt-history');
  if (method === 'GET') {
    action.search = params.toString();
    visit(action.href, { frame: frame.id, history });
  } else {
    visit(action.href, { frame: frame.id, method, body: params, history });
  }
}

function onPopState(event) {
  const state = event.state;
  if (state && state.gtFrame && ID.test(state.gtFrame)) {
    visit(state.url, { frame: state.gtFrame });
    return;
  }
  for (const frame of dirty) visit(location.href, { frame });
  dirty.clear();
}

/* ------------------------------------------------------------------ live components */

async function liveSubmit(root, form, submitter, params = formBody(form, submitter)) {
  if (!params) return;
  let state = liveStates.get(root);
  if (!state) {
    liveStates.set(root, state = { root, token: 0, controller: null, timer: 0, debounce: 0 });
    activeLiveStates.add(state);
  }
  if (state.controller) state.controller.abort();
  const controller = new AbortController();
  const token = ++state.token;
  state.controller = controller;
  const region = root.querySelector('[data-gt-live-status]') || root;
  clearTimeout(state.timer);
  state.timer = busy(root, true, attr(root, 'data-gt-loading-label', 'Loading…'));
  try {
    const csrf = form.querySelector('input[name="_token"]');
    const response = await request(form.action, {
      method: 'POST',
      body: params,
      headers: { 'X-GT-Live': root.id, 'X-CSRF-Token': csrf ? csrf.value : '' },
      signal: controller.signal,
    });
    const type = response.headers.get('Content-Type') || '';
    if (!response.ok || !type.includes('text/html')) {
      let code = '';
      try { code = (await response.json()).error || ''; } catch { /* not JSON */ }
      if (token !== state.token) return;
      const label = code === 'state_expired' ? 'data-gt-expired-label' : code === 'forbidden' ? 'data-gt-forbidden-label' : code === 'invalid_input' || code === 'mass_assignment' ? 'data-gt-invalid-label' : 'data-gt-error-label';
      showError(root, region, attr(root, label, attr(root, 'data-gt-error-label', 'This content could not be updated.')), null, '');
      return;
    }
    const html = await response.text();
    if (token !== state.token) return;
    const next = sanitize(parse(html).body).querySelector(`#${CSS.escape(root.id)}[data-gt-live]`);
    if (!next) throw new Error('component missing');
    morph(root, next);
    root.dispatchEvent(new CustomEvent('gt:live-update', { bubbles: true }));
  } catch (error) {
    if (error && error.name === 'AbortError') return;
    if (token === state.token) showError(root, region, attr(root, 'data-gt-error-label', 'This content could not be updated.'), null, '');
  } finally {
    if (token === state.token) {
      clearTimeout(state.timer);
      busy(root, false);
      state.controller = null;
    }
  }
}

function onModelInput(event) {
  const field = event.target;
  if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement) || !field.name) return;
  const root = field.closest('[data-gt-live]');
  const form = field.form;
  if (!root || !form || !form.hasAttribute('data-gt-live-form')) return;
  const writable = (root.getAttribute('data-gt-live-writable') || '').split(/\s+/);
  if (!writable.includes(field.name)) return;
  const textual = field.localName === 'textarea' || (field.localName === 'input' && !['checkbox', 'radio', 'range', 'color', 'file', 'hidden'].includes(field.type));
  if (textual !== (event.type === 'input')) return; // text: on input (debounced); choices: on change
  let state = liveStates.get(root);
  if (!state) {
    liveStates.set(root, state = { root, token: 0, controller: null, timer: 0, debounce: 0 });
    activeLiveStates.add(state);
  }
  clearTimeout(state.debounce);
  state.debounce = 0;
  if (!formBody(form)) return; // a form containing files is submitted through its native path
  const delay = textual ? Math.min(5000, Math.max(0, Number(root.getAttribute('data-gt-live-debounce')) || 0)) : 0;
  state.debounce = setTimeout(() => {
    state.debounce = 0;
    if (!running || !root.isConnected) return;
    const refresh = form.querySelector('button[name="_gt_live_action"][value="$refresh"]');
    liveSubmit(root, form, refresh);
  }, delay);
}

/* ------------------------------------------------------------------ controllers */

/** Base class of declarative controllers. Listeners registered with listen() are removed on disconnect. */
export class Controller {
  #abort = new AbortController();

  constructor(element, name) {
    this.element = element;
    this.name = name;
  }

  get signal() { return this.#abort.signal; }

  connect() {}

  disconnect() {}

  listen(target, type, handler, options = {}) {
    target.addEventListener(type, handler, { ...options, signal: this.#abort.signal });
  }

  targets(name) {
    return Array.from(this.element.querySelectorAll('[data-gt-target]')).filter((el) => el.getAttribute('data-gt-target').split(/\s+/).includes(`${this.name}.${name}`));
  }

  target(name) {
    return this.targets(name)[0] || null;
  }

  dispatch(type, detail = {}) {
    return this.element.dispatchEvent(new CustomEvent(`${this.name}:${type}`, { bubbles: true, cancelable: true, detail }));
  }

  /** @internal */
  _teardown() { this.#abort.abort(); }
}

function controllerMethod(instance, method) {
  if (!METHOD.test(method) || RESERVED.has(method)) return null;
  let proto = Object.getPrototypeOf(instance);
  while (proto && proto !== Controller.prototype) {
    if (Object.prototype.hasOwnProperty.call(proto, method)) {
      const fn = proto[method];
      return typeof fn === 'function' ? fn : null;
    }
    proto = Object.getPrototypeOf(proto);
  }
  return null;
}

function bindActions(instance, scope) {
  const bound = instance._bound || (instance._bound = new WeakMap());
  const elements = [scope, ...scope.querySelectorAll('[data-gt-action]')].filter((el, index) => el.hasAttribute && (index === 0 || el.hasAttribute('data-gt-action')));
  for (const el of elements) {
    if (instance.element !== el && !instance.element.contains(el)) continue;
    const owner = el.closest(`[data-gt-controller~="${instance.name}"]`);
    if (owner !== instance.element) continue;
    const attached = bound.get(el) || new Map();
    const desired = new Map();
    for (const descriptor of (el.getAttribute('data-gt-action') || '').split(/\s+/)) {
      const match = /^([a-z][a-z0-9:-]{0,31})->([a-z][a-z0-9-]{0,63})#([A-Za-z][A-Za-z0-9]{0,63})$/.exec(descriptor);
      if (!match || match[2] !== instance.name) continue;
      const fn = controllerMethod(instance, match[3]);
      if (!fn) continue;
      desired.set(descriptor, { event: match[1], fn });
    }
    for (const [descriptor, listener] of attached) {
      if (desired.has(descriptor)) continue;
      el.removeEventListener(listener.event, listener.handler);
      attached.delete(descriptor);
    }
    for (const [descriptor, action] of desired) {
      if (attached.has(descriptor)) continue;
      const handler = (event) => action.fn.call(instance, event);
      instance.listen(el, action.event, handler);
      attached.set(descriptor, { event: action.event, handler });
    }
    bound.set(el, attached);
  }
}

function connectElement(el) {
  const names = (el.getAttribute('data-gt-controller') || '').split(/\s+/).filter((name) => NAME.test(name));
  let map = instances.get(el);
  for (const name of names) {
    const Class = registry.get(name);
    if (!Class || (map && map.has(name))) continue;
    if (!map) instances.set(el, map = new Map());
    const instance = new Class(el, name);
    map.set(name, instance);
    instance.connect();
    bindActions(instance, el);
  }
  if (map) for (const [name, instance] of map) if (!names.includes(name)) disconnectInstance(el, name, instance);
}

function disconnectInstance(el, name, instance) {
  instances.get(el).delete(name);
  try { instance.disconnect(); } finally { instance._teardown(); }
}

function disconnectElement(el) {
  const map = instances.get(el);
  if (!map) return;
  for (const [name, instance] of Array.from(map)) disconnectInstance(el, name, instance);
}

function scan(root) {
  const nodes = root.nodeType === 1 ? [root, ...root.querySelectorAll('[data-gt-controller]')] : [];
  for (const el of nodes) if (el.hasAttribute('data-gt-controller')) connectElement(el);
  if (root.nodeType === 1) {
    for (let owner = root; owner; owner = owner.parentElement) {
      const map = instances.get(owner);
      if (map) for (const instance of map.values()) bindActions(instance, root);
    }
  }
}

function forget(root) {
  if (root.nodeType !== 1 || root.isConnected) return;
  for (const el of [root, ...root.querySelectorAll('[data-gt-controller]')]) disconnectElement(el);
  for (const el of [root, ...root.querySelectorAll('[data-gt-live]')]) cancelLive(el);
}

function cancelLive(root) {
  const state = liveStates.get(root);
  if (!state) return;
  state.token++;
  clearTimeout(state.timer);
  clearTimeout(state.debounce);
  state.timer = 0;
  state.debounce = 0;
  if (state.controller) state.controller.abort();
  state.controller = null;
  busy(root, false);
  liveStates.delete(root);
  activeLiveStates.delete(state);
}

/** Register a controller class under a name used in data-gt-controller. Registration is explicit and final. */
export function register(name, Class) {
  if (!NAME.test(name)) throw new TypeError('Controller names must match [a-z][a-z0-9-]{0,63}.');
  if (typeof Class !== 'function' || !(Class.prototype instanceof Controller)) throw new TypeError('Controllers must extend Controller.');
  if (registry.has(name)) throw new Error(`Controller "${name}" is already registered.`);
  registry.set(name, Class);
  if (running) scan(document.documentElement);
}

/* ------------------------------------------------------------------ lifecycle */

/** Start the runtime (idempotent). Called automatically unless <meta name="gt-ui-live" content="manual">. */
export function start() {
  if (running) return;
  if (autoStart) {
    document.removeEventListener('DOMContentLoaded', autoStart);
    autoStart = null;
  }
  const abort = new AbortController();
  const options = { signal: abort.signal };
  document.addEventListener('click', onClick, options);
  document.addEventListener('submit', onSubmit, options);
  document.addEventListener('input', onModelInput, options);
  document.addEventListener('change', onModelInput, options);
  window.addEventListener('popstate', onPopState, options);
  const observer = new MutationObserver((records) => {
    for (const record of records) {
      if (record.type === 'attributes') {
        scan(record.target);
        continue;
      }
      for (const node of record.removedNodes) forget(node);
      for (const node of record.addedNodes) scan(node);
    }
  });
  observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-gt-controller', 'data-gt-action'] });
  running = { abort, observer };
  document.documentElement.classList.add('gt-live-js');
  if (!history.state) history.replaceState({ gtFrame: null, url: location.href }, '', location.href);
  scan(document.documentElement);
}

/** Stop the runtime: remove every listener, disconnect every controller and abort requests in flight. */
export function stop() {
  if (autoStart) {
    document.removeEventListener('DOMContentLoaded', autoStart);
    autoStart = null;
  }
  if (running) {
    running.abort.abort();
    running.observer.disconnect();
    running = null;
  }
  for (const state of frameStates.values()) if (state.controller) state.controller.abort();
  for (const state of Array.from(activeLiveStates)) cancelLive(state.root);
  for (const el of document.querySelectorAll('[data-gt-controller]')) disconnectElement(el);
  document.documentElement.classList.remove('gt-live-js');
}

export const version = VERSION;

const mode = document.querySelector('meta[name="gt-ui-live"]');
if (!mode || mode.getAttribute('content') !== 'manual') {
  if (document.readyState === 'loading') {
    autoStart = () => { autoStart = null; start(); };
    document.addEventListener('DOMContentLoaded', autoStart, { once: true });
  } else start();
}
