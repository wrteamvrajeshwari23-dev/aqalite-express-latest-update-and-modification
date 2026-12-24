// ApexCharts for the dashboards and reports, built from the lean core with only what the panel draws:
// area, bar and donut charts plus the legend. The full build is ~930 kB; register another chart type or feature here
// (e.g. `import 'apexcharts/line'`) before using it in a chart.
import VueApexCharts from 'vue3-apexcharts/core';
import 'apexcharts/area';
import 'apexcharts/bar';
import 'apexcharts/donut';
import 'apexcharts/features/legend';

export default VueApexCharts;
