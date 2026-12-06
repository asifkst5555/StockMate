import * as echarts from 'echarts/core';
import { PieChart } from 'echarts/charts';
import { TooltipComponent, LegendComponent } from 'echarts/components';
import { LabelLayout } from 'echarts/features';
import { CanvasRenderer } from 'echarts/renderers';
import ReactEChartsCore from 'echarts-for-react/lib/core';

echarts.use([
    PieChart,
    TooltipComponent,
    LegendComponent,
    LabelLayout,
    CanvasRenderer,
]);

export { echarts, ReactEChartsCore };
