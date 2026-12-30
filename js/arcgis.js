/**
 * @file
 * Enhances public item descriptions with an optional interactive view.
 */

/**
 * @param {object} Drupal
 *   Drupal behavior and translation API.
 * @param {Function} once
 *   Drupal behavior initialization guard.
 * @param {object} drupalSettings
 *   Drupal settings, including the resolved Maps SDK base.
 */
((Drupal, once, drupalSettings) => {
  const settings = drupalSettings.arcgis || {};
  const usesCdn = settings.usesCdn !== false;
  const sdkBase =
    settings.sdkBase || (usesCdn ? 'https://js.arcgis.com/5.1.27/' : '');
  const assetsPath = settings.assetsPath || '';
  const integrity = settings.integrity || {};
  const theme = 'esri/themes/light/main.css';
  const core = 'core.js';
  const mapComponents = 'map-components/index.js';
  const cleanups = new WeakMap();
  const selector = '[data-arcgis-id]';
  let components;
  let ownedSdk;

  // The browser refuses a public CDN file that differs from its known hash.
  async function importModule(file) {
    const url = `${sdkBase}${file}`;
    if (usesCdn) {
      const script = document.createElement('script');
      script.type = 'module';
      script.crossOrigin = 'anonymous';
      script.integrity = integrity[file];
      script.src = url;
      try {
        await new Promise((resolve, reject) => {
          script.onload = resolve;
          script.onerror = reject;
          document.head.append(script);
        });
      } finally {
        script.remove();
      }
    }
    // After a verified load this returns the same module, not a second copy.
    return import(url);
  }

  // Share one SDK import across all placements, including AJAX replacements.
  async function loadSdk(isActive) {
    if (!sdkBase) {
      throw new Error('The Maps SDK source is not available.');
    }
    if (
      usesCdn &&
      [theme, core, mapComponents].some((file) => !integrity[file])
    ) {
      throw new Error('The Maps SDK files cannot be verified.');
    }
    if (document.readyState !== 'complete') {
      await new Promise((resolve) => {
        window.addEventListener('load', resolve, { once: true });
      });
    }
    // A visitor can close the view while the rest of the page is loading.
    if (!isActive()) return;
    // A theme failure can leave our own SDK loaded. Permit that retry
    // without taking over a separate SDK session or prompting for sign-in.
    if (
      (window.$arcgis && window.$arcgis !== ownedSdk) ||
      window.esriConfig?.request?.useIdentity
    ) {
      throw new Error('A separate ArcGIS session is active.');
    }
    if (!components) {
      window.esriConfig = window.esriConfig || {};
      window.esriConfig.request = window.esriConfig.request || {};
      window.esriConfig.request.useIdentity = false;
      if (assetsPath) {
        window.esriConfig.assetsPath = assetsPath;
      }
      const style = document.createElement('link');
      style.rel = 'stylesheet';
      if (usesCdn) {
        style.crossOrigin = 'anonymous';
        style.integrity = integrity[theme];
      }
      style.href = `${sdkBase}${theme}`;
      const themeLoaded = new Promise((resolve, reject) => {
        style.onload = resolve;
        style.onerror = reject;
      });
      document.head.append(style);
      components = Promise.all([
        themeLoaded,
        // The core bootstrap registers import mappings for map components.
        importModule(core).then(() => {
          ownedSdk = window.$arcgis;
          return importModule(mapComponents);
        }),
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
    if (
      !/^[a-f0-9]{32}$/.test(data.arcgisId) ||
      (!scene && data.arcgisKind !== 'map')
    ) {
      return;
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'button arcgis-item__toggle';
    const message = document.createElement('p');
    message.setAttribute('role', 'status');
    const viewport = document.createElement('div');
    viewport.className = 'arcgis-item__viewport';
    let active;
    let timeout;

    let onEscape;

    function collapse() {
      clearTimeout(timeout);
      // Cancel pending callbacks and let the component release its WebGL view.
      active = null;
      figure.removeEventListener('keydown', onEscape);
      viewport.replaceChildren();
      message.textContent = '';
      button.textContent = scene
        ? Drupal.t('Show scene')
        : Drupal.t('Show map');
      button.setAttribute('aria-expanded', 'false');
    }

    // A control inside the viewer may already have handled Escape.
    onEscape = (event) => {
      if (event.key === 'Escape' && !event.defaultPrevented && active) {
        // Let the SDK close its open panel before closing the whole view.
        const panel = event
          .composedPath()
          .find((node) => node.tagName === 'ARCGIS-EXPAND' && node.expanded);
        if (panel) return;
        event.preventDefault();
        collapse();
        button.focus();
      }
    };

    async function expand() {
      const view = document.createElement(
        scene ? 'arcgis-scene' : 'arcgis-map',
      );
      active = view;
      button.textContent = scene
        ? Drupal.t('Hide scene')
        : Drupal.t('Hide map');
      button.setAttribute('aria-expanded', 'true');
      figure.addEventListener('keydown', onEscape);
      message.textContent = Drupal.t('Loading interactive view…');
      const unavailable = () => {
        if (active === view) {
          collapse();
          message.textContent = Drupal.t(
            'Unable to load this view. Try again or open the original item above.',
          );
        }
      };
      timeout = window.setTimeout(unavailable, 60000);
      try {
        await loadSdk(() => active === view);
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
        const home = add('arcgis-home', 'top-left');
        if (data.arcgisLegend === '1') {
          const legend = add('arcgis-expand', 'top-right');
          legend.setAttribute('expand-tooltip', Drupal.t('Show legend'));
          legend.setAttribute('collapse-tooltip', Drupal.t('Hide legend'));
          add('arcgis-legend', '', legend);
        }
        if (data.arcgisLayers === '1') {
          const layers = add('arcgis-expand', 'top-right');
          layers.setAttribute('expand-tooltip', Drupal.t('Show layers'));
          layers.setAttribute('collapse-tooltip', Drupal.t('Hide layers'));
          add('arcgis-layer-list', '', layers);
        }
        view.addEventListener(
          'arcgisViewReadyChange',
          async function onReady() {
            if (active !== view) return;
            if (view.view?.fatalError) {
              unavailable();
              return;
            }
            // Ignore early notifications until the map or scene is usable.
            if (!view.view?.ready) return;
            view.removeEventListener('arcgisViewReadyChange', onReady);
            clearTimeout(timeout);
            // Let the page scroll while the pointer crosses an embedded map.
            view.view.navigation.mouseWheelZoomEnabled = false;
            message.textContent = Drupal.t(
              'Use the arrow keys to pan and plus or minus to zoom.',
            );
            if (!scene && data.arcgisBounds) {
              const [xmin, ymin, xmax, ymax] = data.arcgisBounds
                .split(',')
                .map(Number);
              const extent = {
                xmin,
                ymin,
                xmax,
                ymax,
                spatialReference: { wkid: 4326 },
              };
              try {
                const Extent = await window.$arcgis.import(
                  '@arcgis/core/geometry/Extent.js',
                );
                if (active === view) {
                  await view.view.goTo(new Extent(extent), { animate: false });
                }
              } catch {
                if (active === view) {
                  message.textContent = Drupal.t(
                    'The requested extent is unavailable. Check the original view above.',
                  );
                }
              }
            }
            // A public item may contain layers with different access rules.
            if (active === view) {
              const layers = view.view.map.layers.toArray();
              // Keep scale-dependent overlays visible on narrow screens.
              if (!scene && !data.arcgisBounds) {
                const limits = layers
                  .filter((layer) => layer.visible)
                  .map((layer) => layer.minScale);
                if (
                  limits.length &&
                  limits.every((limit) => limit > 0 && limit < view.view.scale)
                ) {
                  try {
                    await view.view.goTo(
                      { scale: Math.max(...limits) * 0.99 },
                      { animate: false },
                    );
                  } catch {
                    // Navigation may have been interrupted by the visitor.
                  }
                }
              }
              if (active !== view) {
                return;
              }
              home.viewpoint = view.view.viewpoint.clone();
              const results = await Promise.allSettled(
                layers.map((layer) => layer.load()),
              );
              if (
                active === view &&
                results.some((result) => result.status === 'rejected')
              ) {
                if (results.every((result) => result.status === 'rejected')) {
                  collapse();
                  message.textContent = Drupal.t(
                    'All data layers are unavailable. Check the original item above.',
                  );
                } else {
                  message.textContent = Drupal.t(
                    'Some layers are unavailable. Check the original item for details.',
                  );
                }
              }
            }
          },
        );
        viewport.append(view);
      } catch {
        unavailable();
      }
    }

    collapse();
    button.addEventListener('click', () => {
      if (active) {
        collapse();
      } else {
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

  // Drupal can pass the figure itself when it attaches or unloads a fragment.
  function placements(context) {
    const descendants = context.querySelectorAll(selector);
    return context.matches?.(selector)
      ? [context, ...descendants]
      : descendants;
  }

  Drupal.behaviors.arcgisItem = {
    attach(context) {
      once('arcgis-view', placements(context)).forEach(enhance);
    },
    detach(context, behaviorSettings, trigger) {
      if (trigger === 'unload') {
        once.remove('arcgis-view', placements(context)).forEach((figure) => {
          cleanups.get(figure)?.();
          cleanups.delete(figure);
        });
      }
    },
  };
})(Drupal, once, window.drupalSettings || {});
