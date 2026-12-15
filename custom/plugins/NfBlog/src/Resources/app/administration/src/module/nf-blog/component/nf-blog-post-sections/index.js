import template from './nf-blog-post-sections.html.twig';
import './nf-blog-post-sections.scss';

/**
 * Edits the additional sections (nf_blog_post_section) of a post.
 * The order is stored in `position` (0-based, without gaps).
 */
export default {
    template,

    inject: ['repositoryFactory'],

    props: {
        post: {
            type: Object,
            required: true,
        },

        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    computed: {
        sectionRepository() {
            return this.repositoryFactory.create(this.post.sections.entity, this.post.sections.source);
        },

        sortedSections() {
            return [...this.post.sections].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        },
    },

    methods: {
        uploadTag(section) {
            return `nf-blog-post-section--${section.id}`;
        },

        onAddSection() {
            const section = this.sectionRepository.create(Shopware.Context.api);
            section.postId = this.post.id;
            section.position = this.post.sections.length;
            section.title = '';
            section.content = '';
            section.mediaId = null;

            this.post.sections.add(section);
        },

        onRemoveSection(section) {
            this.post.sections.remove(section.id);
            this.normalizePositions();
        },

        onMove(section, direction) {
            const sections = this.sortedSections;
            const index = sections.findIndex((item) => item.id === section.id);
            const targetIndex = index + direction;

            if (index < 0 || targetIndex < 0 || targetIndex >= sections.length) {
                return;
            }

            [sections[index], sections[targetIndex]] = [sections[targetIndex], sections[index]];
            this.normalizePositions(sections);
        },

        normalizePositions(sections = this.sortedSections) {
            sections.forEach((item, index) => {
                if (item.position !== index) {
                    item.position = index;
                }
            });
        },
    },
};
