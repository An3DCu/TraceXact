<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use flight\Engine;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use TraceXact\Data\About;
use TraceXact\Data\Catalog;
use TraceXact\Data\PositionedRecords;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\AdminWrites;
use TraceXact\Services\ContentRules;
use TraceXact\Services\PositionTaken;

/**
 * This class holds the admin's routes for the shop's content.
 *
 * The gate wants a live token first (401). AdminWrites runs next (403, 403, 429). Then the body
 * is checked (400). An unknown id comes last (404).
 */
final readonly class AdminContentRoutes
{
    public function __construct(
        private Engine $app,
        private Catalog $catalog,
        private PositionedRecords $portfolio,
        private PositionedRecords $team,
        private About $about,
        private AdminWrites $adminWrites,
    ) {}

    public function register(): void
    {
        $routes = [
            'PUT /api/admin/catalog/@id' => $this->changeCatalogItem(...),
            'POST /api/admin/portfolio' => $this->addPortfolioPiece(...),
            'PUT /api/admin/portfolio/@id' => $this->changePortfolioPiece(...),
            'DELETE /api/admin/portfolio/@id' => $this->removePortfolioPiece(...),
            'POST /api/admin/team' => $this->addStaffMember(...),
            'PUT /api/admin/team/@id' => $this->changeStaffMember(...),
            'DELETE /api/admin/team/@id' => $this->removeStaffMember(...),
            'PUT /api/admin/about' => $this->changeAbout(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $this->asAdmin($handler)));
        }
    }

    #[OA\Put(
        path: '/api/admin/catalog/{id}',
        operationId: 'changeCatalogItem',
        summary: 'This changes one catalog item.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/CatalogChange'),
        ),
        tags: ['Admin'],
        parameters: [new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the item as stored.',
                content: new OA\JsonContent(ref: '#/components/schemas/CatalogItem'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function changeCatalogItem(string $id): void
    {
        $fields = ContentRules::catalogChange(JsonBody::fields($this->app->request()));
        $bytes = $this->knownId($id, $this->catalog->find(...));
        $this->catalog->change($bytes, $fields);

        Reply::json($this->app, 200, $this->catalog->find($bytes) ?? throw new Refusal(404));
    }

    #[OA\Post(
        path: '/api/admin/portfolio',
        operationId: 'addPortfolioPiece',
        summary: 'This adds a portfolio piece.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/PortfolioFields'),
        ),
        tags: ['Admin'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'This is the new portfolio piece.',
                content: new OA\JsonContent(ref: '#/components/schemas/PortfolioPiece'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 409, ref: '#/components/responses/PositionTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function addPortfolioPiece(): void
    {
        $this->add($this->portfolio, ContentRules::portfolioFields(JsonBody::fields($this->app->request())));
    }

    #[OA\Put(
        path: '/api/admin/portfolio/{id}',
        operationId: 'changePortfolioPiece',
        summary: 'This changes one portfolio piece.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/PortfolioFields'),
        ),
        tags: ['Admin'],
        parameters: [new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the portfolio piece as stored.',
                content: new OA\JsonContent(ref: '#/components/schemas/PortfolioPiece'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/PositionTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function changePortfolioPiece(string $id): void
    {
        $this->change($this->portfolio, $id, ContentRules::portfolioFields(JsonBody::fields($this->app->request())));
    }

    #[OA\Delete(
        path: '/api/admin/portfolio/{id}',
        operationId: 'removePortfolioPiece',
        summary: 'This removes one portfolio piece.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Admin'],
        parameters: [new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 204, description: 'The portfolio piece is removed.'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function removePortfolioPiece(string $id): void
    {
        $this->remove($this->portfolio, $id);
    }

    #[OA\Post(
        path: '/api/admin/team',
        operationId: 'addStaffMember',
        summary: 'This adds a staff member.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/StaffFields'),
        ),
        tags: ['Admin'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'This is the new staff member.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffMember'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 409, ref: '#/components/responses/PositionTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function addStaffMember(): void
    {
        $this->add($this->team, ContentRules::staffFields(JsonBody::fields($this->app->request())));
    }

    #[OA\Put(
        path: '/api/admin/team/{id}',
        operationId: 'changeStaffMember',
        summary: 'This changes one staff member.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/StaffFields'),
        ),
        tags: ['Admin'],
        parameters: [new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the staff member as stored.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffMember'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/PositionTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function changeStaffMember(string $id): void
    {
        $this->change($this->team, $id, ContentRules::staffFields(JsonBody::fields($this->app->request())));
    }

    #[OA\Delete(
        path: '/api/admin/team/{id}',
        operationId: 'removeStaffMember',
        summary: 'This removes one staff member.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Admin'],
        parameters: [new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 204, description: 'The staff member is removed.'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function removeStaffMember(string $id): void
    {
        $this->remove($this->team, $id);
    }

    #[OA\Put(
        path: '/api/admin/about',
        operationId: 'changeAbout',
        summary: 'This changes the about text.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/AboutFields'),
        ),
        tags: ['Admin'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the about text as stored.',
                content: new OA\JsonContent(ref: '#/components/schemas/About'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function changeAbout(): void
    {
        $this->about->change(ContentRules::aboutText(JsonBody::fields($this->app->request())));

        Reply::json($this->app, 200, ['text' => $this->about->text()]);
    }

    /**
     * This method runs the admin checks before the route's own work.
     *
     * @param Closure $handler It's a route method. It takes the path's id or nothing.
     * @return Closure(string...): void
     */
    private function asAdmin(Closure $handler): Closure
    {
        return function (string ...$params) use ($handler): void {
            $this->adminWrites->allow();
            $handler(...$params);
        };
    }

    /**
     * This method turns the path's id into 16 bytes. A malformed or unknown id gets 404.
     *
     * @param Closure(string): (array<string, mixed>|null) $find
     */
    private function knownId(string $id, Closure $find): string
    {
        try {
            $bytes = UuidV7::fromText($id);
        } catch (InvalidArgumentException) {
            throw new Refusal(404);
        }

        if ($find($bytes) === null) {
            throw new Refusal(404);
        }

        return $bytes;
    }

    /**
     * @param array<string, string|int> $fields
     */
    private function add(PositionedRecords $records, array $fields): void
    {
        try {
            $id = $records->add($fields);
        } catch (PositionTaken) {
            throw self::positionTaken();
        }

        Reply::json($this->app, 201, $records->find($id) ?? throw new Refusal(404));
    }

    /**
     * @param array<string, string|int> $fields
     */
    private function change(PositionedRecords $records, string $id, array $fields): void
    {
        $bytes = $this->knownId($id, $records->find(...));

        try {
            $records->change($bytes, $fields);
        } catch (PositionTaken) {
            throw self::positionTaken();
        }

        Reply::json($this->app, 200, $records->find($bytes) ?? throw new Refusal(404));
    }

    private function remove(PositionedRecords $records, string $id): void
    {
        $bytes = $this->knownId($id, $records->find(...));

        if (!$records->remove($bytes)) {
            throw new Refusal(404);
        }

        $this->app->response()->status(204);
    }

    private static function positionTaken(): Refusal
    {
        return new Refusal(409, ContentRules::POSITION_TAKEN, ContentRules::positionTaken());
    }
}
