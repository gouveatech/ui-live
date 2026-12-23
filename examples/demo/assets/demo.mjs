/*
 * Demo controllers. They extend the runtime's Controller: listeners registered with listen() are removed on
 * disconnect, and actions are bound declaratively (data-gt-action="event->controller#method").
 */
import { Controller, register } from 'gouveatech-ui-live/ui-live.mjs';

/** Dynamic search: submits the plain GET form while typing; the runtime swaps only the results frame. */
class SearchController extends Controller {
  connect() {
    this.timer = 0;
    this.listen(this.element, 'input', (event) => {
      const field = event.target;
      if (!(field instanceof HTMLInputElement) || field.name !== 'q' || !field.form) return;
      clearTimeout(this.timer);
      this.timer = setTimeout(() => field.form.requestSubmit(), 300);
    });
  }

  disconnect() {
    clearTimeout(this.timer);
  }
}

/** Laboratory probe: counts connections, disconnections and clicks so tests can prove listener cleanup. */
const probe = { connects: 0, disconnects: 0, hits: 0 };
Object.defineProperty(window, 'gtProbe', { value: probe, configurable: false, writable: false });

class ProbeController extends Controller {
  connect() {
    probe.connects += 1;
    this.count = 0;
  }

  hit() {
    probe.hits += 1;
    this.count += 1;
    const output = this.target('count');
    if (output) output.textContent = String(this.count);
  }

  disconnect() {
    probe.disconnects += 1;
  }
}

register('search', SearchController);
register('probe', ProbeController);
