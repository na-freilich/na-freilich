const { Application } = Shopware;
const { ApiService } = Shopware.Classes;

/**
 * Client for the migration endpoints (`/api/_action/nf-blog/migration/...`).
 */
class NfBlogMigrationApiService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = '_action/nf-blog/migration') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'nfBlogMigrationService';
    }

    /**
     * @returns {Promise<{sources: Array, runs: Array}>} sources with their last run, newest runs of all sources
     */
    getSources() {
        return this.httpClient
            .get(`${this.getApiBasePath()}/sources`, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Compares the source with the blog, nothing is changed.
     */
    analyze(sourceKey) {
        return this.httpClient
            .post(`${this.getApiBasePath()}/${sourceKey}/analyze`, {}, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {string} sourceKey
     * @param {Object<string, boolean>} options
     * @returns {Promise<Object>} the stored run
     */
    run(sourceKey, options) {
        return this.httpClient
            .post(`${this.getApiBasePath()}/${sourceKey}/run`, { options }, { headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

Application.addServiceProvider('nfBlogMigrationService', (container) => {
    const initContainer = Application.getContainer('init');

    return new NfBlogMigrationApiService(initContainer.httpClient, container.loginService);
});
