import './preview';
import './component';

Shopware.Service('cmsService').registerCmsBlock({
    name: 'order-survey-block',
    label: 'nf-custom-finish-page.blocks.order-survey.label',
    category: 'finish-page',
    component: 'sw-cms-block-order-survey',
    previewComponent: 'sw-cms-preview-order-survey',
    defaultConfig: {
        marginBottom: '20px',
        marginTop: '20px',
        marginLeft: '20px',
        marginRight: '20px',
    },
    slots: {
        surveyContent: 'order-survey',
    },
});
