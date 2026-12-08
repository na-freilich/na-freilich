import './component';
import './config';
import './preview';

Shopware.Service('cmsService').registerCmsElement({
    name: 'order-survey',
    label: 'sw-cms.elements.order-survey.label',
    component: 'sw-cms-el-order-survey',
    configComponent: 'sw-cms-el-config-order-survey',
    previewComponent: 'sw-cms-el-preview-order-survey',
    defaultConfig: {
        title: {
            source: 'static',
            value: null,
        },
        description: {
            source: 'static',
            value: null,
        },
        buttonText: {
            source: 'static',
            value: null,
        },
        successText: {
            source: 'static',
            value: null,
        },
        questions: {
            source: 'static',
            value: [
                { id: 'a1b2c3d4e5f60718293a4b5c6d7e8f01', text: 'Gab es etwas, das Sie fast vom Kauf abgehalten hätte?', placeholder: '' },
                { id: 'a1b2c3d4e5f60718293a4b5c6d7e8f02', text: 'Warum haben Sie bei uns gekauft?', placeholder: '' },
                { id: 'a1b2c3d4e5f60718293a4b5c6d7e8f03', text: 'Wie sind Sie auf uns aufmerksam geworden?', placeholder: '' },
            ],
        },
    },
});
