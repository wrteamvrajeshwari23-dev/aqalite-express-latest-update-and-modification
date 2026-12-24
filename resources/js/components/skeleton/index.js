import SkeletonBlock from './SkeletonBlock.vue';
import SkeletonText from './SkeletonText.vue';
import SkeletonTable from './SkeletonTable.vue';
import SkeletonCards from './SkeletonCards.vue';
import SkeletonList from './SkeletonList.vue';
import SkeletonChart from './SkeletonChart.vue';
import SkeletonGrid from './SkeletonGrid.vue';
import SkeletonForm from './SkeletonForm.vue';
import SkeletonValue from './SkeletonValue.vue';
import SkeletonGhost from './SkeletonGhost.vue';
import { skeletonSource } from './ghost';
import SkeletonPage from './SkeletonPage.vue';

// Loading placeholders, registered globally as <skeleton-block>, <skeleton-text>, <skeleton-table>,
// <skeleton-cards>, <skeleton-list>, <skeleton-chart>, <skeleton-grid>, <skeleton-form>, <skeleton-value>, <skeleton-ghost> (+ v-skeleton-source) and <skeleton-page>. Styles: resources/sass/_skeleton.scss.
export default {
    install(app) {
        app.component('SkeletonBlock', SkeletonBlock);
        app.component('SkeletonText', SkeletonText);
        app.component('SkeletonTable', SkeletonTable);
        app.component('SkeletonCards', SkeletonCards);
        app.component('SkeletonList', SkeletonList);
        app.component('SkeletonChart', SkeletonChart);
        app.component('SkeletonGrid', SkeletonGrid);
        app.component('SkeletonForm', SkeletonForm);
        app.component('SkeletonValue', SkeletonValue);
        app.component('SkeletonGhost', SkeletonGhost);
        app.directive('skeleton-source', skeletonSource);
        app.component('SkeletonPage', SkeletonPage);
    },
};
