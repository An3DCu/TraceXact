<?php

declare(strict_types=1);

namespace TraceXact\Docs;

use OpenApi\Attributes as OA;

// Holds the parts of the OpenAPI spec that belong to no one route. Each route's own part sits on
// the method that registers or serves it. A docblock here would end up in the spec.
#[OA\OpenApi(openapi: '3.2.0')]
#[OA\Info(
    version: '0.2.0-dev',
    description: 'This is the API behind the TraceXact web shop.',
    title: 'TraceXact API',
    license: new OA\License(name: 'MIT', identifier: 'MIT'),
)]
#[OA\Server(url: 'http://localhost:8080', description: 'Docker Compose on this machine.')]
#[OA\Tag(name: 'Health')]
#[OA\Tag(name: 'Sign-in')]
#[OA\Tag(name: 'Accounts')]
#[OA\SecurityScheme(securityScheme: 'accessToken', type: 'http', scheme: 'bearer', bearerFormat: 'JWT')]
#[OA\Schema(
    schema: 'Problem',
    required: ['type', 'title', 'status'],
    properties: [
        new OA\Property(property: 'type', type: 'string', const: 'about:blank'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'status', type: 'integer'),
        new OA\Property(
            property: 'problems',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/FieldProblem'),
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FieldProblem',
    required: ['field', 'code', 'detail'],
    properties: [
        new OA\Property(property: 'field', type: 'string'),
        new OA\Property(
            property: 'code',
            type: 'string',
            enum: ['missing', 'invalid', 'too_short', 'too_long', 'unknown'],
        ),
        new OA\Property(property: 'detail', type: 'string'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewAccount',
    required: ['email', 'password', 'name'],
    properties: [
        new OA\Property(
            property: 'email',
            description: 'Trimmed and lowercased. One @ with a dot after it.',
            type: 'string',
            maxLength: 254,
            pattern: '^[^@\s\x00-\x1f\x7f-\x9f]+@[^@\s\x00-\x1f\x7f-\x9f]+\.[^@\s\x00-\x1f\x7f-\x9f]+$',
        ),
        new OA\Property(
            property: 'password',
            description: 'Never trimmed.',
            type: 'string',
            maxLength: 128,
            minLength: 8,
        ),
        new OA\Property(
            property: 'name',
            description: 'Trimmed. Each run of spaces becomes one.',
            type: 'string',
            maxLength: 60,
            minLength: 1,
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'LogIn',
    required: ['email', 'password'],
    properties: [
        new OA\Property(property: 'email', type: 'string'),
        new OA\Property(property: 'password', type: 'string'),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'SignedIn',
    required: ['access_token', 'expires_in'],
    properties: [
        new OA\Property(property: 'access_token', type: 'string'),
        new OA\Property(property: 'expires_in', type: 'integer', const: 900),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Account',
    required: ['id', 'email', 'name', 'role'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'email', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'role', type: 'string', enum: ['customer', 'staff', 'admin']),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Health',
    required: ['status'],
    properties: [new OA\Property(property: 'status', type: 'string', enum: ['UP', 'DOWN'])],
    type: 'object',
)]
#[OA\Response(
    response: 'FieldProblems',
    description: 'Some fields need a second look.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
        examples: [
            new OA\Examples(
                example: 'fields',
                value: ['type' => 'about:blank', 'title' => 'Some fields need a second look.', 'status' => 400],
            ),
            new OA\Examples(
                example: 'notJson',
                value: ['type' => 'about:blank', 'title' => "The body isn't valid JSON.", 'status' => 400],
            ),
            new OA\Examples(
                example: 'notAnObject',
                value: ['type' => 'about:blank', 'title' => 'Send the fields as a JSON object.', 'status' => 400],
            ),
        ],
    ),
)]
#[OA\Response(
    response: 'SignInFirst',
    description: 'Sign in first.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'WrongLogIn',
    description: 'Wrong email or password.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'NotFromShop',
    description: "This request didn't come from the shop.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'NotAllowed',
    description: "Your account can't do that.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'EmailTaken',
    description: "That email can't be used.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'TooLarge',
    description: 'The request is too large.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'NotJson',
    description: 'Send the body as JSON.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'TooManyTries',
    description: 'Too many tries.',
    headers: [new OA\Header(header: 'Retry-After', required: true, schema: new OA\Schema(type: 'integer'))],
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'ServerError',
    description: 'Something went wrong on our side.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
final class Spec {}
