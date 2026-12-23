/**
 * @file
 * Chart.js defaults and colors taken from the theme tokens.
 *
 * Colors of the JPF charts (jpf_charts) come from their roles: dataset option
 * "jpfRole" (or "jpfRoles", one per bar) and reference line (annotation)
 * option "jpfRole".
 */

/* global Chart */
((Chart) => {
  const styles = getComputedStyle(document.documentElement);
  const token = (name) => styles.getPropertyValue(`--jpf-${name}`).trim();
  const roles = {
    ball: token('color-brand'),
    lucky: token('color-lucky'),
    accent: token('color-accent-light'),
    muted: token('color-text-muted'),
    expected: token('color-text-loud'),
    loss: token('color-negative'),
    refund: token('color-brand-light'),
    win: token('color-positive'),
    'big-win': token('color-gold'),
  };

  // Translucent label background (bars stay visible under the labels).
  const surface = token('color-surface');
  const labelBackground = /^#[\da-f]{6}$/i.test(surface)
    ? `${surface}b3`
    : surface;

  Chart.defaults.color = token('color-text-muted');
  Chart.defaults.borderColor = token('color-line');
  Chart.defaults.font.family = token('font-sans');
  // Legend markers: dataset point styles (a line for chance).
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  // Height given by the CSS (css/charts.css), readable on small screens.
  Chart.defaults.maintainAspectRatio = false;

  // No animation at all with reduced motion (Chart.js animates by default).
  const reducedMotion = window.matchMedia(
    '(prefers-reduced-motion: reduce)',
  ).matches;

  if (reducedMotion) {
    Chart.defaults.animation = false;
  }

  const colorDataset = (dataset) => {
    const colors = dataset.jpfRoles
      ? dataset.jpfRoles.map((role) => roles[role])
      : roles[dataset.jpfRole];

    if (colors) {
      dataset.backgroundColor = colors;
      dataset.borderColor = colors;
    }

    // Chance (expected values): dashed line over the bars.
    if (dataset.jpfRole === 'expected') {
      dataset.borderDash = [6, 4];
      dataset.borderWidth = 2;
      dataset.pointRadius = 2;
      dataset.pointStyle = 'line';
      dataset.order = -1;
    }
  };

  const colorAnnotation = (annotation) => {
    const color = roles[annotation.jpfRole];

    if (color) {
      annotation.borderColor = color;
      annotation.borderDash = [6, 4];
      annotation.label = {
        ...annotation.label,
        backgroundColor: labelBackground,
        color,
      };
    }
  };

  // Progressive line: points drawn one after the other (line charts, motion
  // allowed), replayed on each reset: when the chart is first visible (scroll,
  // hidden tab) and when another dataset is selected.
  // See the Chart.js "Progressive Line" sample.
  const progressiveDuration = 1500;
  const progressiveAnimation = (points) => {
    const delayBetweenPoints = progressiveDuration / Math.max(points, 1);
    // Each point animated once per run (a new run replays the animation).
    const delay = (axis) => (context) => {
      if (context.type !== 'data' || context[axis] === context.chart.jpfRun) {
        return 0;
      }
      context[axis] = context.chart.jpfRun;

      return context.index * delayBetweenPoints;
    };
    // Each point starts from the previous one (the baseline for the first).
    const previousY = (context) => {
      const previous = context.chart.getDatasetMeta(context.datasetIndex).data[
        context.index - 1
      ];

      return previous
        ? previous.getProps(['y'], true).y
        : context.chart.scales.y?.getPixelForValue(0);
    };

    return {
      x: {
        type: 'number',
        easing: 'linear',
        duration: delayBetweenPoints,
        from: Number.NaN,
        delay: delay('jpfXStarted'),
      },
      y: {
        type: 'number',
        easing: 'linear',
        duration: delayBetweenPoints,
        from: previousY,
        delay: delay('jpfYStarted'),
      },
    };
  };

  Chart.register({
    id: 'jpfThemeRoles',
    // Raw configuration, before the options are resolved.
    beforeInit(chart) {
      chart.config.data.datasets.forEach(colorDataset);

      if (chart.config.type === 'line' && !reducedMotion) {
        chart.jpfRun = 0;
        chart.config.options.animation = progressiveAnimation(
          chart.config.data.labels?.length ?? 0,
        );
      }
      Object.values(
        chart.config.options.plugins?.annotation?.annotations ?? {},
      ).forEach(colorAnnotation);
    },
    // New progressive run on each reset (first visibility, dataset select).
    reset(chart) {
      if (chart.jpfRun !== undefined) {
        chart.jpfRun += 1;
      }
    },
    afterInit(chart) {
      if (chart.jpfRun === undefined) {
        return;
      }

      chart.jpfObserver = new IntersectionObserver(
        (entries) => {
          if (!entries.some((entry) => entry.isIntersecting)) {
            return;
          }
          chart.jpfObserver.disconnect();
          chart.reset();
          chart.update();
        },
        { threshold: 0.3 },
      );
      chart.jpfObserver.observe(chart.canvas);
    },
    // Destroyed before being visible (e.g. Drupal behaviors detached).
    afterDestroy(chart) {
      chart.jpfObserver?.disconnect();
    },
  });
})(Chart);
