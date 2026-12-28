/**
 * @file
 * Verifies attach and unload with the figure as the Drupal behavior context.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('a manually loaded view survives reattach and cleans up on root unload', () => {
  const document = {
    addEventListener() {},
    removeEventListener() {},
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
  const figure = {
    dataset: { arcgisId: '0123456789abcdef0123456789abcdef', arcgisKind: 'map' },
    children: [],
    matches: (value) => value === selector,
    // querySelectorAll omits the context element itself.
    querySelectorAll: () => [],
    append(...children) {
      this.children.push(...children);
    },
  };

  const initialized = new WeakSet();
  const once = (_id, elements) => Array.from(elements).filter((element) => {
    if (initialized.has(element)) return false;
    initialized.add(element);
    return true;
  });
  once.remove = (_id, elements) => Array.from(elements).filter((element) => initialized.delete(element));

  const Drupal = { behaviors: {}, t: (value) => value };
  const script = fs.readFileSync(path.join(__dirname, '../js/arcgis.js'), 'utf8');
  vm.runInNewContext(script, { Drupal, document, once, clearTimeout });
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

test('Escape closes an open view before the SDK request starts', async () => {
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
        focus() {},
      });
    },
  });
  const figure = {
    dataset: {
      arcgisId: '0123456789abcdef0123456789abcdef',
      arcgisKind: 'scene',
    },
    matches: () => true,
    querySelectorAll: () => [],
    append(button) {
      this.button = button;
    },
  };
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
  Drupal.behaviors.arcgisItem.attach(figure);
  assert.equal(figure.button.textContent, 'Show scene');
  figure.button.dispatchEvent(new Event('click'));
  document.dispatchEvent(Object.assign(new Event('keydown'), { key: 'Escape' }));
  document.readyState = 'complete';
  window.dispatchEvent(new Event('load'));
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(contacts, 0);
  assert.equal(figure.button.textContent, 'Show scene');
});

for (const action of ['close', 'unload']) {
  test(action + ' before window load prevents an SDK request', async () => {
    const window = new EventTarget();
    window.setTimeout = setTimeout;
    let contacts = 0;
    const document = {
      readyState: 'loading',
      addEventListener() {},
      removeEventListener() {},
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
    const figure = {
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
    };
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
