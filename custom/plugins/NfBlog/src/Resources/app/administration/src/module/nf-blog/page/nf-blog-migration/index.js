import template from './nf-blog-migration.html.twig';
import './nf-blog-migration.scss';

const { Mixin } = Shopware;

const ENTITIES = ['category', 'author', 'post'];

/** Detail routes of the imported records, to link them from the messages of a run. */
const DETAIL_ROUTES = {
    category: 'nf.blog.category.detail',
    author: 'nf.blog.author.detail',
    post: 'nf.blog.post.detail',
};

/**
 * Tab "Migration": import content from other blog plugins.
 *
 * On top the available sources, below the state of the selected source (what is in the
 * source, what is imported, what is new), the import options and the result of the last run.
 */
export default {
    template,

    inject: ['nfBlogMigrationService', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            sources: [],
            runs: [],
            selectedSourceKey: null,
            // run shown in the result card; null = last run of the selected source
            selectedRunId: null,
            analysis: null,
            options: {},
            isLoading: true,
            isAnalyzing: false,
            isRunning: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        selectedSource() {
            return this.sources.find((source) => source.key === this.selectedSourceKey) || null;
        },

        shownRun() {
            if (this.selectedRunId) {
                const run = this.runs.find((item) => item.id === this.selectedRunId);
                if (run) {
                    return run;
                }
            }

            return this.selectedSource?.lastRun || null;
        },

        analysisRows() {
            if (!this.analysis?.entities) {
                return [];
            }

            return ENTITIES
                .filter((entity) => this.analysis.entities[entity])
                .map((entity) => ({ entity, ...this.analysis.entities[entity] }));
        },

        runRows() {
            const entities = this.shownRun?.result?.entities;
            if (!entities) {
                return [];
            }

            return ENTITIES
                .filter((entity) => entities[entity])
                .map((entity) => ({ entity, ...entities[entity] }));
        },

        isBusy() {
            return this.isLoading || this.isAnalyzing || this.isRunning;
        },

        hasPending() {
            return (this.analysis?.pending || 0) > 0;
        },

        canImport() {
            return this.acl.can('nf_blog.creator')
                && !!this.selectedSource?.available
                && !!this.analysis
                && !this.isBusy
                && (this.hasPending || !!this.options.overwrite);
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        async createdComponent() {
            await this.loadSources();

            const preferred = this.sources.find((source) => source.available) || this.sources[0];
            if (preferred) {
                await this.onSelectSource(preferred.key);
            }
        },

        async loadSources() {
            this.isLoading = true;

            try {
                const { sources, runs } = await this.nfBlogMigrationService.getSources();
                this.sources = sources;
                this.runs = runs;
            } catch (error) {
                this.showError(error);
            } finally {
                this.isLoading = false;
            }
        },

        async onSelectSource(sourceKey) {
            if (this.isRunning) {
                return;
            }

            this.selectedSourceKey = sourceKey;
            this.selectedRunId = null;
            this.analysis = null;
            this.options = Object.fromEntries(
                (this.selectedSource?.options || []).map((option) => [option.name, option.default]),
            );

            await this.analyze();
        },

        /**
         * Checks again whether the source has something that is not imported yet.
         */
        async onRefresh() {
            await this.loadSources();
            await this.analyze();
        },

        async analyze() {
            if (!this.selectedSource?.available) {
                this.analysis = null;

                return;
            }

            this.isAnalyzing = true;

            try {
                this.analysis = await this.nfBlogMigrationService.analyze(this.selectedSource.key);
            } catch (error) {
                this.analysis = null;
                this.showError(error);
            } finally {
                this.isAnalyzing = false;
            }
        },

        async onImport() {
            if (!this.canImport) {
                return;
            }

            this.isRunning = true;

            try {
                const run = await this.nfBlogMigrationService.run(this.selectedSource.key, this.options);
                this.selectedRunId = null;
                this.options.overwrite = false;

                if (run.status === 'success') {
                    this.createNotificationSuccess({ message: this.runSummary(run) });
                } else {
                    this.createNotificationWarning({ message: this.runSummary(run) });
                }
            } catch (error) {
                this.showError(error);
            } finally {
                this.isRunning = false;
            }

            await this.onRefresh();
        },

        /**
         * Shows a run of the history in the result card.
         */
        async onSelectRun(run) {
            if (run.source !== this.selectedSourceKey && this.sources.some((source) => source.key === run.source)) {
                await this.onSelectSource(run.source);
            }

            this.selectedRunId = run.id;
        },

        showError(error) {
            const message = error?.response?.data?.errors?.[0]?.detail
                || error?.message
                || this.$tc('global.notification.unspecifiedSaveErrorMessage');

            this.createNotificationError({ message });
        },

        sourceName(sourceKey) {
            return this.sources.find((source) => source.key === sourceKey)?.name || sourceKey;
        },

        sourceState(source) {
            if (!source.available) {
                return this.$tc('nf-blog.migration.sources.stateUnavailable');
            }

            if (!source.lastRun) {
                return this.$tc('nf-blog.migration.sources.stateNeverRun');
            }

            return this.$tc('nf-blog.migration.sources.stateLastRun', 0, {
                date: this.formatDate(source.lastRun.startedAt),
                summary: this.runSummary(source.lastRun),
            });
        },

        /**
         * "25 posts, 4 categories imported" – only what was written, or what was skipped.
         */
        runSummary(run) {
            const entities = run?.result?.entities || {};
            const parts = [];
            let skipped = 0;
            let failed = 0;

            ENTITIES.forEach((entity) => {
                const counters = entities[entity];
                if (!counters) {
                    return;
                }

                const written = counters.imported + counters.updated;
                if (written > 0) {
                    parts.push(`${written} ${this.entityLabel(entity, written)}`);
                }
                skipped += counters.skipped;
                failed += counters.failed;
            });

            let summary = parts.length > 0
                ? this.$tc('nf-blog.migration.run.summaryImported', 0, { items: parts.join(', ') })
                : this.$tc('nf-blog.migration.run.summaryNothing');

            if (skipped > 0) {
                summary += ` ${this.$tc('nf-blog.migration.run.summarySkipped', 0, { count: skipped })}`;
            }
            if (failed > 0) {
                summary += ` ${this.$tc('nf-blog.migration.run.summaryFailed', 0, { count: failed })}`;
            }

            return summary;
        },

        entityLabel(entity, count = 2) {
            return this.$tc(`nf-blog.migration.entities.${entity}`, count);
        },

        statusLabel(status) {
            return this.$tc(`nf-blog.migration.status.${status}`);
        },

        optionLabel(name) {
            const key = `nf-blog.migration.options.${name}.label`;

            return this.$te(key) ? this.$tc(key) : name;
        },

        optionHelpText(name) {
            const key = `nf-blog.migration.options.${name}.helpText`;

            return this.$te(key) ? this.$tc(key) : null;
        },

        /**
         * Messages are translated by their code, the English text of the server is the fallback.
         */
        messageText(message) {
            const key = `nf-blog.migration.messages.${message.code}`;
            if (!this.$te(key)) {
                return message.message;
            }

            const parameters = { ...message.parameters };
            if (parameters.usage && this.$te(`nf-blog.migration.usage.${parameters.usage}`)) {
                parameters.usage = this.$tc(`nf-blog.migration.usage.${parameters.usage}`);
            }
            if (parameters.entity && this.$te(`nf-blog.migration.entities.${parameters.entity}`)) {
                parameters.entity = this.entityLabel(parameters.entity, 1);
            }

            return this.$tc(key, 0, parameters);
        },

        messageSubject(message) {
            if (!message.entity) {
                return null;
            }

            return `${this.entityLabel(message.entity, 1)} „${message.label || message.sourceId}“`;
        },

        messageRoute(message) {
            if (!message.targetId || !DETAIL_ROUTES[message.entity]) {
                return null;
            }

            return { name: DETAIL_ROUTES[message.entity], params: { id: message.targetId } };
        },

        formatDate(date) {
            return this.dateFilter(date, { hour: '2-digit', minute: '2-digit' });
        },
    },
};
