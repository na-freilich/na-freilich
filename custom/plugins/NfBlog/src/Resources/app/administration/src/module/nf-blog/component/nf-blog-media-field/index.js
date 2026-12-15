import template from './nf-blog-media-field.html.twig';

/**
 * Single image field: upload, drag & drop or pick from the media library.
 *
 * Usage: <nf-blog-media-field v-model:media-id="post.coverMediaId" upload-tag="..." />
 */
export default {
    template,

    emits: ['update:mediaId'],

    props: {
        mediaId: {
            type: String,
            required: false,
            default: null,
        },

        uploadTag: {
            type: String,
            required: true,
        },

        label: {
            type: String,
            required: false,
            default: '',
        },

        helpText: {
            type: String,
            required: false,
            default: '',
        },

        defaultFolder: {
            type: String,
            required: false,
            default: 'nf_blog_post',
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

    methods: {
        onUploadFinish({ targetId }) {
            this.$emit('update:mediaId', targetId);
        },

        onMediaDrop(media) {
            if (media?.id) {
                this.$emit('update:mediaId', media.id);
            }
        },

        onRemove() {
            this.$emit('update:mediaId', null);
        },

        onOpenMediaModal() {
            this.showMediaModal = true;
        },

        onCloseMediaModal() {
            this.showMediaModal = false;
        },

        onMediaSelection(selection) {
            const [media] = selection ?? [];

            if (media?.id) {
                this.$emit('update:mediaId', media.id);
            }
        },
    },
};
