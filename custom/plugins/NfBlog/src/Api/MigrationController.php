<?php declare(strict_types=1);

namespace NaFreilich\Blog\Api;

use NaFreilich\Blog\DataMigration\MigrationService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Backs the tab "Migration" of the blog module in the administration.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class MigrationController
{
    private const HISTORY_LIMIT = 10;

    public function __construct(private readonly MigrationService $migrationService)
    {
    }

    /**
     * The sources with their last run, and the newest runs of all sources.
     */
    #[Route(
        path: '/api/_action/nf-blog/migration/sources',
        name: 'api.action.nf-blog.migration.sources',
        defaults: ['_acl' => ['nf_blog_post:read']],
        methods: ['GET']
    )]
    public function sources(): JsonResponse
    {
        return new JsonResponse([
            'sources' => $this->migrationService->getSources(),
            'runs' => $this->migrationService->getRuns(self::HISTORY_LIMIT),
        ]);
    }

    /**
     * Compares a source with the blog, nothing is changed.
     */
    #[Route(
        path: '/api/_action/nf-blog/migration/{source}/analyze',
        name: 'api.action.nf-blog.migration.analyze',
        defaults: ['_acl' => ['nf_blog_post:read']],
        methods: ['POST']
    )]
    public function analyze(string $source, Context $context): JsonResponse
    {
        return new JsonResponse($this->migrationService->analyze($source, $context));
    }

    /**
     * Runs the import and returns the stored run.
     */
    #[Route(
        path: '/api/_action/nf-blog/migration/{source}/run',
        name: 'api.action.nf-blog.migration.run',
        defaults: ['_acl' => ['nf_blog_post:create', 'nf_blog_category:create', 'nf_blog_author:create']],
        methods: ['POST']
    )]
    public function run(string $source, Request $request, Context $context): JsonResponse
    {
        $options = $request->request->all('options');
        $contextSource = $context->getSource();
        $userId = $contextSource instanceof AdminApiSource ? $contextSource->getUserId() : null;

        return new JsonResponse($this->migrationService->run($source, $options, $context, $userId));
    }
}
