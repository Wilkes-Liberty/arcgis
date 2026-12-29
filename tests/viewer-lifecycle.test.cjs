/**
 * @file
 * Verifies attach and unload with the figure as the Drupal behavior context.
 */
const assert = require('node:assert/strict');
const { getEventListeners } = require('node:events');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('a manually loaded view survives reattach and cleans up on root unload', () => {
  const document = {
    head: {
      append() {
        assert.fail('Attaching an on-request placement must not fetch the SDK.');
      },
    },
    createElement() {
      return {
        setAttribute() {},
        addEventListener() {},
        replaceChildren() {},
        remove() {
          figure.children.splice(figure.children.indexOf(this), 1);
        },
      };
    },
  };

  const selector = '[data-arcgis-id]';
  const figure = Object.assign(new EventTarget(), {
    dataset: { arcgisId: '0123456789abcdef0123456789abcdef', arcgisKind: 'map' },
    children: [],
    matches: (value) => value === selector,
    // querySelectorAll omits the context element itself.
    querySelectorAll: () => [],
    append(...children) {
      this.children.push(...children);
    },
  });

  const initialized = new WeakSet();
  const once = (_id, elements) => Array.from(elements).filter((element) => {
    if (initialized.has(element)) return false;
    initialized.add(element);
    return true;
  });
  once.remove = (_id, elements) => Array.from(elements).filter((element) => initialized.delete(element));

  const Drupal = { behaviors: {}, t: (value) => value };
  const script = fs.readFileSync(path.join(__dirname, '../js/arcgis.js'), 'utf8');
  vm.runInNewContext(script, { Drupal, document, once, clearTimeout, window: {} });
  const behavior = Drupal.behaviors.arcgisItem;
  behavior.attach(figure);
  assert.equal(figure.children[0].textContent, 'Show map');
  assert.equal(figure.children.length, 3);

  behavior.attach(figure);
  assert.equal(figure.children.length, 3);

  behavior.detach(figure, {}, 'serialize');
  assert.equal(figure.children.length, 3);

  behavior.detach(figure, {}, 'unload');
  assert.equal(figure.children.length, 0);

  behavior.attach(figure);
  assert.equal(figure.children.length, 3);
});

test('Escape closes only its own viewer and restores the toggle focus', async (t) => {
  const window = new EventTarget();
  window.setTimeout = setTimeout;
  let contacts = 0;
  const document = Object.assign(new EventTarget(), {
    readyState: 'loading',
    head: {
      append(style) {
        contacts++;
        style.onerror();
      },
    },
    createElement() {
      return Object.assign(new EventTarget(), {
        setAttribute() {},
        replaceChildren() {},
        remove() {},
        focus() {
          document.activeElement = this;
        },
      });
    },
  });
  const once = (_key, elements) => elements;
  once.remove = once;
  const Drupal = { behaviors: {}, t: (text) => text };
  const script = fs.readFileSync(path.join(__dirname, '../js/arcgis.js'), 'utf8');
  vm.runInNewContext(script, {
    Drupal,
    document,
    once,
    window,
    clearTimeout,
    AbortController,
  });
  const behavior = Drupal.behaviors.arcgisItem;
  function placement(kind) {
    const figure = Object.assign(new EventTarget(), {
      dataset: {
        arcgisId: '0123456789abcdef0123456789abcdef',
        arcgisKind: kind,
      },
      matches: () => true,
      querySelectorAll: () => [],
      append(button) {
        this.button = button;
      },
    });
    behavior.attach(figure);
    figure.button.dispatchEvent(new Event('click'));
    return figure;
  }

  function escapeKey() {
    return Object.assign(new Event('keydown', { cancelable: true }), {
      key: 'Escape',
    });
  }

  const map = placement('map');
  const scene = placement('scene');
  t.after(() => {
    behavior.detach(map, {}, 'unload');
    behavior.detach(scene, {}, 'unload');
  });
  const caller = document.createElement('input');
  caller.focus();
  // An Escape outside either figure belongs to the caller.
  const outside = escapeKey();
  document.dispatchEvent(outside);
  assert.equal(outside.defaultPrevented, false);
  assert.equal(document.activeElement, caller);
  assert.equal(map.button.textContent, 'Hide map');
  assert.equal(scene.button.textContent, 'Hide scene');

  // A control in the scene may already have consumed Escape.
  const handled = escapeKey();
  handled.preventDefault();
  scene.dispatchEvent(handled);
  assert.equal(scene.button.textContent, 'Hide scene');

  const escape = escapeKey();
  scene.dispatchEvent(escape);
  assert.equal(escape.defaultPrevented, true);
  assert.equal(document.activeElement, scene.button);
  assert.equal(scene.button.textContent, 'Show scene');
  assert.equal(map.button.textContent, 'Hide map');
  assert.equal(getEventListeners(scene, 'keydown').length, 0);

  // Closing with the toggle and unloading an open view also remove listeners.
  map.button.dispatchEvent(new Event('click'));
  assert.equal(map.button.textContent, 'Show map');
  assert.equal(getEventListeners(map, 'keydown').length, 0);
  map.button.dispatchEvent(new Event('click'));
  assert.equal(getEventListeners(map, 'keydown').length, 1);
  behavior.detach(map, {}, 'unload');
  assert.equal(getEventListeners(map, 'keydown').length, 0);
  assert.equal(getEventListeners(document, 'keydown').length, 0);
  document.readyState = 'complete';
  window.dispatchEvent(new Event('load'));
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(contacts, 0);
});

test('a site-hosted SDK base never contacts js.arcgis.com', async () => {
  const window = new EventTarget();
  window.setTimeout = setTimeout;
  window.drupalSettings = {
    arcgis: {
      sdkBase: '/libraries/arcgis-js-api/5.1/',
      assetsPath: '/libraries/arcgis-js-api/5.1/',
      usesCdn: false,
      available: true,
    },
  };
  const hrefs = [];
  const document = {
    readyState: 'complete',
    head: {
      append(style) {
        hrefs.push(style.href);
        style.onerror();
      },
    },
    createElement() {
      return Object.assign(new EventTarget(), {
        setAttribute() {},
        replaceChildren() {},
        remove() {},
      });
    },
  };
  const figure = Object.assign(new EventTarget(), {
    dataset: {
      arcgisId: '0123456789abcdef0123456789abcdef',
      arcgisKind: 'map',
    },
    matches: () => true,
    querySelectorAll: () => [],
    append(button) {
      this.button = button;
    },
  });
  const once = (_key, elements) => elements;
  once.remove = once;
  const Drupal = { behaviors: {}, t: (text) => text };
  const script = fs.readFileSync(path.join(__dirname, '../js/arcgis.js'), 'utf8');
  vm.runInNewContext(script, { Drupal, document, once, window, clearTimeout, AbortController });
  const behavior = Drupal.behaviors.arcgisItem;
  behavior.attach(figure);
  figure.button.dispatchEvent(new Event('click'));
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(hrefs.length, 1);
  assert.equal(hrefs[0], '/libraries/arcgis-js-api/5.1/esri/themes/light/main.css');
  assert.ok(hrefs.every((href) => {
    const host = new URL(href, 'https://example.invalid').hostname;
    return host !== 'js.arcgis.com' && !host.endsWith('.js.arcgis.com');
  }));
  behavior.detach(figure, {}, 'unload');
});

for (const action of ['close', 'unload']) {
  test(action + ' before window load prevents an SDK request', async () => {
    const window = new EventTarget();
    window.setTimeout = setTimeout;
    let contacts = 0;
    const document = {
      readyState: 'loading',
      head: {
        append(style) {
          contacts++;
          style.onerror();
        },
      },
      createElement() {
        return Object.assign(new EventTarget(), {
          setAttribute() {},
          replaceChildren() {},
          remove() {},
        });
      },
    };
    const figure = Object.assign(new EventTarget(), {
      dataset: {
        arcgisId: '0123456789abcdef0123456789abcdef',
        arcgisKind: 'map',
        arcgisAuto: '1',
      },
      matches: () => true,
      querySelectorAll: () => [],
      append(button) {
        this.button = button;
      },
    });
    const once = (_key, elements) => elements;
    once.remove = once;
    const Drupal = { behaviors: {}, t: (text) => text };
    const script = fs.readFileSync(path.join(__dirname, '../js/arcgis.js'), 'utf8');
    vm.runInNewContext(script, { Drupal, document, once, window, clearTimeout, AbortController });
    const behavior = Drupal.behaviors.arcgisItem;
    behavior.attach(figure);
    if (action === 'close') {
      figure.button.dispatchEvent(new Event('click'));
    }
    else {
      behavior.detach(figure, {}, 'unload');
    }
    document.readyState = 'complete';
    window.dispatchEvent(new Event('load'));
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(contacts, 0);
  });
}
