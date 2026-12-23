/**
 * @file
 * Enhances public item descriptions with an optional interactive view.
 */

((Drupal, once) => {
  const cleanups = new WeakMap();
  let components;

  // Share one SDK import across all placements, including AJAX replacements.
  async function loadSdk() {
    if (document.readyState !== 'complete') {
      await new Promise((resolve) => {
        window.addEventListener('load', resolve, { once: true });
      });
    }
    if (!components) {
      // This viewer supports anonymous items only. Do not take over an
      // existing SDK session or prompt visitors for layer credentials.
      if (window.$arcgis || window.esriConfig?.request?.useIdentity) {
        throw new Error('A separate ArcGIS session is active.');
      }
      window.esriConfig ??= {};
      window.esriConfig.request ??= {};
      window.esriConfig.request.useIdentity = false;
      const style = document.createElement('link');
      style.rel = 'stylesheet';
      style.href = 'https://js.arcgis.com/5.1/esri/themes/light/main.css';
      const theme = new Promise((resolve, reject) => {
        style.onload = resolve;
        style.onerror = reject;
      });
      document.head.append(style);
      components = Promise.all([
        theme,
        // The core bootstrap registers import mappings for map components.
        import('https://js.arcgis.com/5.1/core.js').then(() =>
          import('https://js.arcgis.com/5.1/map-components/index.js'),
        ),
      ]).catch((error) => {
        style.remove();
        components = null;
        throw error;
      });
    }
    return components;
  }

  function enhance(figure) {
    const data = figure.dataset;
    const scene = data.arcgisKind === 'scene';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'button arcgis-item__toggle';
    const message = document.createElement('p');
    message.setAttribute('role', 'status');
    const viewport = document.createElement('div');
    viewport.className = 'arcgis-item__viewport';
    let active;
    let timeout;

    function collapse() {
      clearTimeout(timeout);
      // Cancel pending callbacks and let the component release its WebGL view.
      active = null;
      viewport.replaceChildren();
      message.textContent = '';
      button.textContent = scene ? Drupal.t('Show scene') : Drupal.t('Show map');
      button.setAttribute('aria-expanded', 'false');
    }

    async function expand() {
      const view = document.createElement(scene ? 'arcgis-scene' : 'arcgis-map');
      active = view;
      button.textContent = scene ? Drupal.t('Hide scene') : Drupal.t('Hide map');
      button.setAttribute('aria-expanded', 'true');
      message.textContent = Drupal.t('Loading interactive view…');
      const unavailable = () => {
        if (active === view) {
          collapse();
          message.textContent = Drupal.t('Unable to load this view. Try again or open the original item above.');
        }
      };
      timeout = window.setTimeout(unavailable, 60000);
      try {
        await loadSdk();
        if (active !== view) {
          return;
        }
        view.setAttribute('item-id', data.arcgisId);
        view.setAttribute('aria-label', data.arcgisName);
        const add = (tag, position, parent = view) => {
          const component = document.createElement(tag);
          if (position) {
            component.slot = position;
          }
          parent.append(component);
          return component;
        };
        add('arcgis-zoom', 'top-left');
        add('arcgis-home', 'top-left');
        if (data.arcgisLegend === '1') {
          add('arcgis-legend', '', add('arcgis-expand', 'top-right'));
        }
        if (data.arcgisLayers === '1') {
          add('arcgis-layer-list', '', add('arcgis-expand', 'top-right'));
        }
        view.addEventListener('arcgisViewReadyChange', async () => {
          if (active !== view || !view.view?.ready) {
            return;
          }
          clearTimeout(timeout);
          message.textContent = Drupal.t('Use the arrow keys to pan and plus or minus to zoom.');
          if (!scene && data.arcgisBounds) {
            const [xmin, ymin, xmax, ymax] = data.arcgisBounds.split(',').map(Number);
            const extent = { xmin, ymin, xmax, ymax, spatialReference: { wkid: 4326 } };
            try {
              const Extent = await window.$arcgis.import('@arcgis/core/geometry/Extent.js');
              if (active === view) {
                await view.view.goTo(new Extent(extent), { animate: false });
              }
            }
            catch {
              if (active === view) {
                message.textContent = Drupal.t('The requested extent is unavailable. Check the original view above.');
              }
            }
          }
          // A public item may contain layers with different access rules.
          if (active === view) {
            const results = await Promise.allSettled(
              view.view.map.layers.toArray().map((layer) => layer.load()),
            );
            if (active === view && results.some((result) => result.status === 'rejected')) {
              message.textContent = Drupal.t('Some layers are unavailable. Check the original item for details.');
            }
          }
        }, { once: true });
        viewport.append(view);
      }
      catch {
        unavailable();
      }
    }

    collapse();
    button.addEventListener('click', () => {
      if (active) {
        collapse();
      }
      else {
        expand();
      }
    });
    figure.append(button, message, viewport);
    if (data.arcgisAuto === '1') {
      expand();
    }
    cleanups.set(figure, () => {
      collapse();
      button.remove();
      message.remove();
      viewport.remove();
    });
  }

  Drupal.behaviors.arcgisItem = {
    attach(context) {
      once('arcgis-view', '[data-arcgis-id]', context).forEach(enhance);
    },
    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once.remove('arcgis-view', '[data-arcgis-id]', context).forEach((figure) => {
          cleanups.get(figure)?.();
          cleanups.delete(figure);
        });
      }
    },
  };
})(Drupal, once);
