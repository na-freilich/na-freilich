import OrderPromotionPlugin from './plugin/order-promotion.plugin';
import UpsellingTimerPlugin from './plugin/upselling-timer.plugin';
import PostPurchaseSurveyPlugin from './plugin/post-purchase-survey.plugin';

window.PluginManager.register('OrderPromotionPlugin', OrderPromotionPlugin, '[data-order-promotion-plugin]');

PluginManager.register('UpsellingTimerPlugin', UpsellingTimerPlugin, '[data-nf-upselling-timer]');

PluginManager.register('PostPurchaseSurveyPlugin', PostPurchaseSurveyPlugin, '[data-post-purchase-survey-plugin]');
