/**
 * @file
 * Chart.js tooltips (dataset option "jpfTooltips"), dataset selects
 * ("data-jpf-chart" select: shows the dataset of the selected index) and
 * charts tabs ("data-jpf-charts-switch") of the JPF charts.
 */

/* global Chart */
((Drupal, once, Chart) => {
  const { callbacks } = Chart.defaults.plugins.tooltip;
  const defaultLabel = callbacks.label;

  callbacks.label = function label(context) {
    const tooltip = context.dataset.jpfTooltips?.[context.dataIndex];

    return typeof tooltip === 'string'
      ? tooltip
      : defaultLabel.call(this, context);
  };

  Drupal.behaviors.jpfChartsSelect = {
    attach(context) {
      once('jpf-charts-select', 'select[data-jpf-chart]', context).forEach(
        (select) => {
          select.addEventListener('change', () => {
            const chart =
              Drupal.chartjsCharts?.instances[select.dataset.jpfChart];

            if (!chart) {
              return;
            }

            [...chart.data.datasets.keys()].forEach((index) => {
              chart.setDatasetVisibility(index, index === Number(select.value));
            });
            // Reset: the animation of the shown dataset is replayed.
            chart.reset();
            chart.update();
          });
        },
      );
    },
  };

  Drupal.behaviors.jpfChartsSwitch = {
    attach(context) {
      once('jpf-charts-switch', '[data-jpf-charts-switch]', context).forEach(
        (element) => {
          const tabs = [...element.querySelectorAll('[role="tab"]')];
          const select = (tab) => {
            tabs.forEach((item) => {
              const selected = item === tab;
              item.setAttribute('aria-selected', String(selected));
              item.tabIndex = selected ? 0 : -1;
              document.getElementById(
                item.getAttribute('aria-controls'),
              ).hidden = !selected;
            });
          };

          tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => select(tab));
            // Arrow, Home and End keys move between the tabs (WAI-ARIA tabs
            // pattern, automatic activation).
            tab.addEventListener('keydown', (event) => {
              const targets = {
                ArrowRight: (index + 1) % tabs.length,
                ArrowLeft: (index - 1 + tabs.length) % tabs.length,
                Home: 0,
                End: tabs.length - 1,
              };
              const next = tabs[targets[event.key]];

              if (!next) {
                return;
              }

              // No scroll of the page (or of an overflowing container).
              event.preventDefault();
              select(next);
              next.focus();
            });
          });
        },
      );
    },
  };
})(Drupal, once, Chart);
