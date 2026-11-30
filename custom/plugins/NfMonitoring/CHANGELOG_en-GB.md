# 1.0.0
- Register other Shopware 6 shops with an access key and secret, or a static health-check token
- Check interval in the plugin configuration; the recipient is set on the flow mail action
- Scheduled call of `/api/_info/system-health-check?context=pre_rollout`
- Flow "Shop unavailable" with a mail template, triggered when a shop becomes unhealthy
