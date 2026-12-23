/**
 * @file
 * Motion toggle: pauses every animation of the page (WCAG 2.2.2).
 *
 * State on the root element (data-jpf-motion="paused", see motion-toggle.css),
 * kept for the next pages (local storage).
 */

((Drupal, once) => {
  const storageKey = 'jpfMotionPaused';

  const isPaused = () => {
    try {
      return window.localStorage.getItem(storageKey) === '1';
    } catch {
      return false;
    }
  };

  const setPaused = (paused) => {
    if (paused) {
      document.documentElement.dataset.jpfMotion = 'paused';
    } else {
      delete document.documentElement.dataset.jpfMotion;
    }

    try {
      window.localStorage.setItem(storageKey, paused ? '1' : '0');
    } catch {
      // Storage unavailable (e.g. private browsing): this page only.
    }
  };

  Drupal.behaviors.jpfMotionToggle = {
    attach(context) {
      once('jpf-motion-toggle', '.motion-toggle', context).forEach((button) => {
        const paused = isPaused();
        setPaused(paused);
        button.setAttribute('aria-pressed', String(paused));
        button.hidden = false;

        button.addEventListener('click', () => {
          const next = button.getAttribute('aria-pressed') !== 'true';
          button.setAttribute('aria-pressed', String(next));
          setPaused(next);
        });
      });
    },
  };
})(Drupal, once);
