import template from './nf-blog-post-gallery.html.twig';
import './nf-blog-post-gallery.scss';

/**
 * Edits the gallery (nf_blog_post_media) of a post: upload, pick from library,
 * reorder and remove. The order is stored in `position` (0-based, without gaps).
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

    data() {
        return {
            showMediaModal: false,
        };
    },

    computed: {
        galleryRepository() {
            return this.repositoryFactory.create(this.post.gallery.entity, this.post.gallery.source);
        },

        sortedGallery() {
            return [...this.post.gallery].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        },

        uploadTag() {
            return `nf-blog-post-gallery--${this.post.id}`;
        },
    },

    methods: {
        addMedia(mediaId) {
            if (!mediaId || this.post.gallery.some((item) => item.mediaId === mediaId)) {
                return;
            }

            const item = this.galleryRepository.create(Shopware.Context.api);
            item.postId = this.post.id;
            item.mediaId = mediaId;
            item.position = this.post.gallery.length;

            this.post.gallery.add(item);
        },

        onUploadFinish({ targetId }) {
            this.addMedia(targetId);
        },

        onMediaDrop(media) {
            this.addMedia(media?.id);
        },

        onOpenMediaModal() {
            this.showMediaModal = true;
        },

        onCloseMediaModal() {
            this.showMediaModal = false;
        },

        onMediaSelection(selection) {
            (selection ?? []).forEach((media) => this.addMedia(media.id));
        },

        onRemove(item) {
            this.post.gallery.remove(item.id);
            this.normalizePositions();
        },

        onMove(item, direction) {
            const items = this.sortedGallery;
            const index = items.findIndex((entry) => entry.id === item.id);
            const targetIndex = index + direction;

            if (index < 0 || targetIndex < 0 || targetIndex >= items.length) {
                return;
            }

            [items[index], items[targetIndex]] = [items[targetIndex], items[index]];
            this.normalizePositions(items);
        },

        normalizePositions(items = this.sortedGallery) {
            items.forEach((entry, index) => {
                if (entry.position !== index) {
                    entry.position = index;
                }
            });
        },
    },
};
