const { Criteria } = Shopware.Data;

Shopware.Component.override('sw-cms-list', {
    data() {
        return {
            finishCmsPageIds: [],
        };
    },

    methods: {
        async createdComponent() {
            await this.loadFinishCmsPageIds();
            await this.$super('createdComponent');
        },

        async loadFinishCmsPageIds() {
            const ids = [];

            try {
                const criteria = new Criteria(1, 500);
                criteria.addFilter(Criteria.equals('configurationKey', 'NfCustomFinishPage.config.cmsPageId'));

                const configs = await this.repositoryFactory.create('system_config').search(criteria);
                configs.forEach((row) => {
                    const id = this.normalizeConfigId(row.configurationValue);
                    if (id && !ids.includes(id)) {
                        ids.push(id);
                    }
                });
            } catch (e) {
                const values = await this.systemConfigApiService.getValues('NfCustomFinishPage.config').catch(() => ({}));
                const id = this.normalizeConfigId(values['NfCustomFinishPage.config.cmsPageId']);
                if (id) {
                    ids.push(id);
                }
            }

            this.finishCmsPageIds = ids;
        },

        normalizeConfigId(value) {
            if (!value) {
                return null;
            }
            if (typeof value === 'string') {
                return value;
            }
            if (typeof value === 'object' && value._value) {
                return value._value;
            }

            return null;
        },

        layoutIsLinked(pageId) {
            if (this.finishCmsPageIds.includes(pageId)) {
                return true;
            }

            return this.$super('layoutIsLinked', pageId);
        },
    },
});
