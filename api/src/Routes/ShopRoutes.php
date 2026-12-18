<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use OpenApi\Attributes as OA;
use TraceXact\Data\About;
use TraceXact\Data\Catalog;
use TraceXact\Data\PositionedRecords;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;

/**
 * This class holds the four open routes the shop's pages read. Each has a window of its own per
 * address.
 */
final readonly class ShopRoutes
{
    public function __construct(
        private Engine $app,
        private Catalog $catalog,
        private PositionedRecords $portfolio,
        private PositionedRecords $team,
        private About $about,
        private RateLimiter $limiter,
    ) {}

    public function register(): void
    {
        $this->app->route('GET /api/catalog', Reply::guarded($this->app, $this->listCatalog(...)));
        $this->app->route('GET /api/portfolio', Reply::guarded($this->app, $this->listPortfolio(...)));
        $this->app->route('GET /api/team', Reply::guarded($this->app, $this->listTeam(...)));
        $this->app->route('GET /api/about', Reply::guarded($this->app, $this->readAbout(...)));
    }

    #[OA\Get(
        path: '/api/catalog',
        operationId: 'listCatalog',
        summary: 'This lists the nine catalog items in full.',
        tags: ['Shop'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are the nine catalog items.',
                content: new OA\JsonContent(ref: '#/components/schemas/CatalogList'),
            ),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function listCatalog(): void
    {
        $this->limit(Limit::Catalog);
        Reply::json($this->app, 200, ['items' => $this->catalog->all()]);
    }

    #[OA\Get(
        path: '/api/portfolio',
        operationId: 'listPortfolio',
        summary: 'This lists the portfolio pieces.',
        tags: ['Shop'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are the portfolio pieces.',
                content: new OA\JsonContent(ref: '#/components/schemas/PortfolioList'),
            ),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function listPortfolio(): void
    {
        $this->limit(Limit::Portfolio);
        Reply::json($this->app, 200, ['items' => $this->portfolio->all()]);
    }

    #[OA\Get(
        path: '/api/team',
        operationId: 'listTeam',
        summary: 'This lists the staff.',
        tags: ['Shop'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are the staff.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffList'),
            ),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function listTeam(): void
    {
        $this->limit(Limit::Team);
        Reply::json($this->app, 200, ['items' => $this->team->all()]);
    }

    #[OA\Get(
        path: '/api/about',
        operationId: 'readAbout',
        summary: 'This reads the about text.',
        tags: ['Shop'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the about text.',
                content: new OA\JsonContent(ref: '#/components/schemas/About'),
            ),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function readAbout(): void
    {
        $this->limit(Limit::About);
        Reply::json($this->app, 200, ['text' => $this->about->text()]);
    }

    /**
     * @throws Refusal The status is 429. The refusal carries the wait.
     */
    private function limit(Limit $limit): void
    {
        $wait = $this->limiter->take([[$limit, $this->app->request()->ip]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }
    }
}
