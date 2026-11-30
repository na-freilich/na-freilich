import template from './nf-monitoring-list.html.twig';
import './nf-monitoring-list.scss';

const { Mixin, Data: { Criteria } } = Shopware;

const STATUS_VALUE = {
    error: 0,
    warning: 1,
    ok: 2,
};

const STATUS_COLOR = {
    error: '#de294c',
    warning: '#e0a100',
    ok: '#1f8a3b',
    unknown: '#8c8c8c',
};

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            sites: [],
            isLoading: false,
            isSaving: false,
            isDeleting: false,
            currentSite: null,
            isNew: false,
            siteToDelete: null,
            checkingId: null,
            historySite: null,
            historyEntries: [],
            chartEntries: [],
            historyLoading: false,
            historyPageLoading: false,
            historyFrom: null,
            historyTo: null,
            historyPage: 1,
            historyLimit: 10,
            historyTotal: 0,
            currentCheck: null,
            statisticsTab: 'state',
            historyInstance: 0,
            historyBody: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        siteRepository() {
            return this.repositoryFactory.create('nf_monitored_site');
        },

        checkRepository() {
            return this.repositoryFactory.create('nf_monitored_site_check');
        },

        columns() {
            return [
                {
                    property: 'name',
                    label: this.$t('nf-monitoring.list.name'),
                    primary: true,
                },
                {
                    property: 'baseUrl',
                    label: this.$t('nf-monitoring.list.url'),
                },
                {
                    property: 'active',
                    label: this.$t('nf-monitoring.list.active'),
                },
                {
                    property: 'lastStatus',
                    label: this.$t('nf-monitoring.list.status'),
                },
                {
                    property: 'lastCheckedAt',
                    label: this.$t('nf-monitoring.list.checkedAt'),
                },
                {
                    property: 'lastMessage',
                    label: this.$t('nf-monitoring.list.message'),
                    sortable: false,
                },
            ];
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },

        statisticsTabs() {
            return [
                {
                    name: 'state',
                    label: this.$t('nf-monitoring.list.currentState'),
                },
                {
                    name: 'archive',
                    label: this.$t('nf-monitoring.list.archive'),
                },
            ];
        },

        historyColumns() {
            return [
                {
                    property: 'checkedAt',
                    label: this.$t('nf-monitoring.list.checkedAt'),
                    primary: true,
                },
                {
                    property: 'healthy',
                    label: this.$t('nf-monitoring.list.status'),
                },
                {
                    property: 'httpStatus',
                    label: this.$t('nf-monitoring.list.http'),
                },
                {
                    property: 'durationMs',
                    label: this.$t('nf-monitoring.list.duration'),
                },
                {
                    property: 'message',
                    label: this.$t('nf-monitoring.list.message'),
                    sortable: false,
                },
            ];
        },

        currentChecks() {
            const details = this.currentCheck && this.currentCheck.details;
            if (!details) {
                return [];
            }

            if (Array.isArray(details.checks)) {
                return details.checks;
            }

            return Array.isArray(details) ? details : [];
        },

        statusSummary() {
            const summary = { ok: 0, warning: 0, error: 0 };
            this.chartEntries.forEach((entry) => {
                const status = this.statusOf(entry);
                if (summary[status] !== undefined) {
                    summary[status] += 1;
                }
            });

            return summary;
        },

        chartPoints() {
            return this.chartEntries.map((entry) => {
                const status = this.statusOf(entry);
                const checkedAt = entry.checkedAt ? new Date(entry.checkedAt).getTime() : null;

                return {
                    x: checkedAt,
                    y: STATUS_VALUE[status] ?? 0,
                    status,
                };
            }).filter((point) => Number.isFinite(point.x));
        },

        chartLayout() {
            const points = this.chartPoints;
            if (!points.length) {
                return null;
            }

            const width = 640;
            const height = 220;
            const plotLeft = 88;
            const plotRight = width - 16;
            const plotTop = 16;
            const plotBottom = height - 36;
            const plotWidth = plotRight - plotLeft;
            const plotHeight = plotBottom - plotTop;
            const minX = points[0].x;
            const maxX = points[points.length - 1].x;
            const span = Math.max(maxX - minX, 1);
            const xOf = (value) => {
                if (points.length === 1) {
                    return plotLeft + (plotWidth / 2);
                }

                return plotLeft + ((value - minX) / span) * plotWidth;
            };
            const yOf = (value) => plotTop + ((2 - value) / 2) * plotHeight;
            const placed = points.map((point) => ({
                cx: xOf(point.x),
                cy: yOf(point.y),
                color: STATUS_COLOR[point.status] || STATUS_COLOR.unknown,
                title: `${this.formatChartDate(point.x, span)} · ${this.$t('nf-monitoring.status.' + point.status)}`,
            }));
            let path = `M ${placed[0].cx} ${placed[0].cy}`;
            placed.slice(1).forEach((point) => {
                path += ` H ${point.cx} V ${point.cy}`;
            });

            const dayLabels = [];
            points.forEach((point, index) => {
                const text = this.formatChartDay(point.x);
                const existing = dayLabels.find((label) => label.text === text);
                if (existing) {
                    existing.x = placed[index].cx;
                    return;
                }
                dayLabels.push({
                    x: placed[index].cx,
                    text,
                });
            });
            const minGap = 40;
            const xLabels = [];
            dayLabels.forEach((label, index) => {
                const previous = xLabels[xLabels.length - 1];
                const isLast = index === dayLabels.length - 1;
                if (!previous) {
                    xLabels.push({ ...label });
                    return;
                }
                if (label.x - previous.x < minGap) {
                    if (isLast) {
                        xLabels[xLabels.length - 1] = { ...label };
                    }
                    return;
                }
                if (!isLast && dayLabels[dayLabels.length - 1].x - label.x < minGap) {
                    return;
                }
                xLabels.push({ ...label });
            });
            xLabels.forEach((label, index) => {
                if (xLabels.length === 1) {
                    label.anchor = 'middle';
                    return;
                }
                if (index === 0) {
                    label.anchor = 'start';
                    label.x = Math.max(label.x, plotLeft);
                    return;
                }
                if (index === xLabels.length - 1) {
                    label.anchor = 'end';
                    label.x = Math.min(label.x, plotRight);
                    return;
                }
                label.anchor = 'middle';
            });

            return {
                viewBox: `0 0 ${width} ${height}`,
                plotLeft,
                plotRight,
                axisY: height - 12,
                path,
                points: placed,
                yLabels: [2, 1, 0].map((value) => ({
                    y: yOf(value),
                    text: this.$t(`nf-monitoring.status.${value === 2 ? 'ok' : value === 1 ? 'warning' : 'error'}`),
                })),
                xLabels,
            };
        },
    },

    created() {
        this.loadSites();
    },

    methods: {
        loadSites() {
            this.isLoading = true;
            const criteria = new Criteria(1, 500);
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return this.siteRepository.search(criteria, Shopware.Context.api)
                .then((result) => {
                    this.sites = result;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        statusOf(item) {
            if (!item) {
                return 'unknown';
            }

            if (item.lastStatus === 'ok' || item.lastStatus === 'warning' || item.lastStatus === 'error') {
                return item.lastStatus;
            }

            const storedLevel = item.details && item.details.level;
            if (storedLevel === 'ok' || storedLevel === 'warning' || storedLevel === 'error') {
                return storedLevel;
            }

            if (item.healthy === true) {
                return 'ok';
            }

            if (item.healthy == null && item.checkedAt == null) {
                return 'unknown';
            }

            const http = Number(item.httpStatus);
            if (Number.isFinite(http) && http >= 200 && http < 400) {
                return 'warning';
            }

            return 'error';
        },

        statusLabel(item) {
            const status = this.statusOf(item);
            if (status === 'unknown') {
                return this.$t('nf-monitoring.status.unknown');
            }

            return this.$t(`nf-monitoring.status.${status}`);
        },

        checkLevel(check) {
            const status = String((check && check.status) || '');
            if (status === 'WARNING') {
                return 'warning';
            }

            if (status === 'OK' && check.healthy !== false) {
                return 'ok';
            }

            return 'error';
        },

        normalizeDay(value) {
            if (!value) {
                return null;
            }

            if (value instanceof Date && !Number.isNaN(value.getTime())) {
                const month = String(value.getMonth() + 1).padStart(2, '0');
                const day = String(value.getDate()).padStart(2, '0');

                return `${value.getFullYear()}-${month}-${day}`;
            }

            const match = String(value).match(/^(\d{4}-\d{2}-\d{2})/);

            return match ? match[1] : null;
        },

        onCreate() {
            const site = this.siteRepository.create(Shopware.Context.api);
            site.active = true;
            site.authType = 'integration';
            site.accessKey = '';
            site.secretAccessKey = '';
            site.baseUrl = '';
            site.name = '';
            this.currentSite = site;
            this.isNew = true;
        },

        onEdit(item) {
            this.currentSite = item;
            this.isNew = false;
        },

        onCloseDetail() {
            this.currentSite = null;
            this.isNew = false;
        },

        onSave() {
            const site = this.currentSite;
            if (!site) {
                return;
            }

            site.authType = 'integration';
            const secret = site.secretAccessKey || '';
            if (!site.name || !site.baseUrl || !site.accessKey || secret === '') {
                this.createNotificationError({
                    message: this.$t('nf-monitoring.detail.required'),
                });

                return;
            }

            this.isSaving = true;
            this.siteRepository.save(site, Shopware.Context.api)
                .then(() => {
                    this.createNotificationSuccess({
                        message: this.$t('nf-monitoring.list.saved'),
                    });
                    this.onCloseDetail();

                    return this.loadSites();
                })
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || error.message,
                    });
                })
                .finally(() => {
                    this.isSaving = false;
                });
        },

        onDelete(item) {
            this.siteToDelete = item;
        },

        onConfirmDelete() {
            if (!this.siteToDelete) {
                return;
            }

            this.isDeleting = true;
            this.siteRepository.delete(this.siteToDelete.id, Shopware.Context.api)
                .then(() => {
                    this.createNotificationSuccess({
                        message: this.$t('nf-monitoring.list.deleted'),
                    });
                    this.siteToDelete = null;

                    return this.loadSites();
                })
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || error.message,
                    });
                })
                .finally(() => {
                    this.isDeleting = false;
                });
        },

        clearHistoryData() {
            this.historyEntries = [];
            this.chartEntries = [];
            this.currentCheck = null;
            this.historyFrom = null;
            this.historyTo = null;
            this.historyPage = 1;
            this.historyTotal = 0;
            this.statisticsTab = 'state';
            this.historyLoading = false;
            this.historyPageLoading = false;
        },

        onHistory(item) {
            const today = new Date();
            const from = new Date();
            from.setDate(today.getDate() - 6);
            const open = () => {
                this.historyInstance += 1;
                const instance = this.historyInstance;
                this.clearHistoryData();
                this.historyFrom = this.normalizeDay(from);
                this.historyTo = this.normalizeDay(today);
                this.historySite = item;
                this.historyBody = false;
                this.$nextTick(() => {
                    if (this.historyInstance !== instance || !this.historySite) {
                        return;
                    }
                    this.historyBody = true;
                    this.loadHistory();
                });
            };

            if (!this.historySite) {
                open();
                return;
            }

            this.historyBody = false;
            this.$nextTick(() => {
                this.historySite = null;
                this.$nextTick(open);
            });
        },

        historyRange() {
            let from = this.normalizeDay(this.historyFrom);
            let to = this.normalizeDay(this.historyTo);
            if (from && to && from > to) {
                const swap = from;
                from = to;
                to = swap;
                this.historyFrom = from;
                this.historyTo = to;
            }

            const range = {};
            if (from) {
                range.gte = `${from} 00:00:00.000`;
            }
            if (to) {
                range.lte = `${to} 23:59:59.999`;
            }

            return Object.keys(range).length ? range : null;
        },

        rangedCriteria(page, limit) {
            const criteria = new Criteria(page, limit);
            criteria.addFilter(Criteria.equals('monitoredSiteId', this.historySite.id));
            const range = this.historyRange();
            if (range) {
                criteria.addFilter(Criteria.range('checkedAt', range));
            }
            criteria.addSorting(Criteria.sort('checkedAt', 'DESC'));

            return criteria;
        },

        collectEntries(result) {
            const entries = [];
            if (result && typeof result.forEach === 'function') {
                result.forEach((entry) => entries.push(entry));
            }

            return entries;
        },

        loadHistory() {
            if (!this.historySite) {
                return Promise.resolve();
            }

            this.historyPage = 1;
            this.historyLoading = true;
            this.historyPageLoading = true;

            const currentCriteria = new Criteria(1, 1);
            currentCriteria.addFilter(Criteria.equals('monitoredSiteId', this.historySite.id));
            currentCriteria.addSorting(Criteria.sort('checkedAt', 'DESC'));

            return Promise.all([
                this.checkRepository.search(this.rangedCriteria(1, 500), Shopware.Context.api),
                this.checkRepository.search(this.rangedCriteria(1, this.historyLimit), Shopware.Context.api),
                this.checkRepository.search(currentCriteria, Shopware.Context.api),
            ]).then(([chart, page, current]) => {
                this.chartEntries = this.collectEntries(chart).reverse();
                this.historyEntries = this.collectEntries(page);
                this.historyTotal = Number(page.total ?? this.historyEntries.length);
                this.currentCheck = typeof current.first === 'function' ? current.first() : ((current && current[0]) || null);
            }).catch((error) => {
                this.createNotificationError({
                    message: error?.response?.data?.errors?.[0]?.detail || error.message,
                });
            }).finally(() => {
                this.historyLoading = false;
                this.historyPageLoading = false;
            });
        },

        onHistoryPageChange(pagination) {
            this.historyPage = pagination.page;
            if (pagination.limit) {
                this.historyLimit = pagination.limit;
            }
            this.loadHistoryPage();
        },

        loadHistoryPage() {
            if (!this.historySite) {
                return Promise.resolve();
            }

            this.historyPageLoading = true;

            return this.checkRepository.search(this.rangedCriteria(this.historyPage, this.historyLimit), Shopware.Context.api)
                .then((page) => {
                    this.historyEntries = this.collectEntries(page);
                    this.historyTotal = Number(page.total ?? this.historyEntries.length);
                })
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.errors?.[0]?.detail || error.message,
                    });
                })
                .finally(() => {
                    this.historyPageLoading = false;
                });
        },

        onStatisticsTab(tab) {
            this.statisticsTab = tab;
        },

        formatChartDay(timestamp) {
            const date = new Date(timestamp);
            const day = String(date.getDate()).padStart(2, '0');
            const month = String(date.getMonth() + 1).padStart(2, '0');

            return `${day}.${month}`;
        },

        formatChartDate(timestamp, span) {
            const date = new Date(timestamp);
            const day = String(date.getDate()).padStart(2, '0');
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const hours = String(date.getHours()).padStart(2, '0');
            const minutes = String(date.getMinutes()).padStart(2, '0');
            if (span < 36 * 60 * 60 * 1000) {
                return `${day}.${month} ${hours}:${minutes}`;
            }

            return `${day}.${month}`;
        },

        onCloseHistory() {
            if (!this.historySite) {
                return;
            }

            this.historyBody = false;
            this.$nextTick(() => {
                this.historySite = null;
                this.clearHistoryData();
            });
        },

        onCheck(item) {
            this.checkingId = item.id;
            const httpClient = Shopware.Application.getContainer('init').httpClient;

            httpClient.post(`/_action/nf-monitoring/site/${item.id}/check`, {}, {
                headers: {
                    Accept: 'application/vnd.api+json',
                    Authorization: `Bearer ${Shopware.Context.api.authToken.access}`,
                    'Content-Type': 'application/json',
                },
            })
                .then((response) => {
                    const payload = response.data || {};
                    if (payload.lastStatus === 'ok') {
                        this.createNotificationSuccess({
                            message: this.$t('nf-monitoring.list.checkOk', { name: item.name }),
                        });
                    } else if (payload.lastStatus === 'warning') {
                        this.createNotificationWarning({
                            message: this.$t('nf-monitoring.list.checkWarning', {
                                name: item.name,
                                message: payload.lastMessage || '',
                            }),
                        });
                    } else {
                        this.createNotificationError({
                            message: this.$t('nf-monitoring.list.checkFailed', {
                                name: item.name,
                                message: payload.lastMessage || '',
                            }),
                        });
                    }

                    return this.loadSites();
                })
                .catch((error) => {
                    this.createNotificationError({
                        message: error?.response?.data?.message || error.message,
                    });
                })
                .finally(() => {
                    this.checkingId = null;
                });
        },
    },
};
