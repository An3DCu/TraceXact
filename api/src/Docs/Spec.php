<?php

declare(strict_types=1);

namespace TraceXact\Docs;

use OpenApi\Attributes as OA;

// This file holds the parts of the OpenAPI spec that belong to no one route. Each route's own part
// sits on the method that registers or serves it. A docblock here would end up in the spec.
#[OA\OpenApi(openapi: '3.2.0')]
#[OA\Info(
    version: '0.4.0-dev',
    description: 'This is the API behind the TraceXact web shop.',
    title: 'TraceXact API',
    license: new OA\License(name: 'MIT', identifier: 'MIT'),
)]
#[OA\Server(url: 'http://localhost:8080', description: 'Docker Compose on this machine.')]
#[OA\Tag(name: 'Health')]
#[OA\Tag(name: 'Sign-in')]
#[OA\Tag(name: 'Accounts')]
#[OA\Tag(name: 'Shop')]
#[OA\Tag(name: 'Cart')]
#[OA\Tag(name: 'Payments')]
#[OA\Tag(name: 'Orders')]
#[OA\Tag(name: 'Staff')]
#[OA\Tag(name: 'Admin')]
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
            enum: ['missing', 'invalid', 'too_short', 'too_long', 'unknown', 'taken'],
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
    schema: 'StaffAccounts',
    required: ['items'],
    properties: [
        new OA\Property(
            property: 'items',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/Account'),
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ResetEmail',
    required: ['email'],
    properties: [
        new OA\Property(
            property: 'email',
            description: 'Trimmed and lowercased. One @ with a dot after it.',
            type: 'string',
            maxLength: 254,
            pattern: '^[^@\s\x00-\x1f\x7f-\x9f]+@[^@\s\x00-\x1f\x7f-\x9f]+\.[^@\s\x00-\x1f\x7f-\x9f]+$',
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'NewPassword',
    required: ['token', 'password'],
    properties: [
        new OA\Property(
            property: 'token',
            description: "It stands behind the # of the link.",
            type: 'string',
        ),
        new OA\Property(
            property: 'password',
            description: 'Never trimmed.',
            type: 'string',
            maxLength: 128,
            minLength: 8,
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'FormerStaffEmail',
    required: ['email'],
    properties: [
        new OA\Property(
            property: 'email',
            description: 'Trimmed and lowercased. One @ with a dot after it.',
            type: 'string',
            maxLength: 254,
            pattern: '^[^@\s\x00-\x1f\x7f-\x9f]+@[^@\s\x00-\x1f\x7f-\x9f]+\.[^@\s\x00-\x1f\x7f-\x9f]+$',
        ),
    ],
    type: 'object',
    additionalProperties: false,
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
#[OA\Schema(
    schema: 'CatalogItem',
    required: ['id', 'name', 'material', 'price_cents', 'description'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'name',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 40,
            minLength: 1,
        ),
        new OA\Property(property: 'material', type: 'string', enum: ['wood', 'glass', 'metal']),
        new OA\Property(property: 'price_cents', description: 'Whole euro cents.', type: 'integer', maximum: 100000, minimum: 1),
        new OA\Property(
            property: 'description',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 400,
            minLength: 1,
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CatalogList',
    required: ['items'],
    properties: [
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/CatalogItem')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CatalogChange',
    required: ['name', 'description', 'price_cents'],
    properties: [
        new OA\Property(
            property: 'name',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 40,
            minLength: 1,
        ),
        new OA\Property(
            property: 'description',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 400,
            minLength: 1,
        ),
        new OA\Property(property: 'price_cents', description: 'Whole euro cents.', type: 'integer', maximum: 100000, minimum: 1),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'PortfolioPiece',
    required: ['id', 'title', 'description', 'position'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'title',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 1,
        ),
        new OA\Property(
            property: 'description',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 400,
            minLength: 0,
        ),
        new OA\Property(property: 'position', description: 'No two records in the list share one.', type: 'integer', maximum: 999, minimum: 1),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PortfolioList',
    required: ['items'],
    properties: [
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/PortfolioPiece')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PortfolioFields',
    required: ['title', 'description', 'position'],
    properties: [
        new OA\Property(
            property: 'title',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 1,
        ),
        new OA\Property(
            property: 'description',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 400,
            minLength: 0,
        ),
        new OA\Property(property: 'position', description: 'No two records in the list share one.', type: 'integer', maximum: 999, minimum: 1),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'StaffMember',
    required: ['id', 'name', 'job', 'about', 'position'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'name',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 1,
        ),
        new OA\Property(
            property: 'job',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 40,
            minLength: 1,
        ),
        new OA\Property(
            property: 'about',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 300,
            minLength: 1,
        ),
        new OA\Property(property: 'position', description: 'No two records in the list share one.', type: 'integer', maximum: 999, minimum: 1),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'StaffList',
    required: ['items'],
    properties: [
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/StaffMember')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'StaffFields',
    required: ['name', 'job', 'about', 'position'],
    properties: [
        new OA\Property(
            property: 'name',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 1,
        ),
        new OA\Property(
            property: 'job',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 40,
            minLength: 1,
        ),
        new OA\Property(
            property: 'about',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 300,
            minLength: 1,
        ),
        new OA\Property(property: 'position', description: 'No two records in the list share one.', type: 'integer', maximum: 999, minimum: 1),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'About',
    required: ['text'],
    properties: [
        new OA\Property(
            property: 'text',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 2000,
            minLength: 1,
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'AboutFields',
    required: ['text'],
    properties: [
        new OA\Property(
            property: 'text',
            description: 'Trimmed. Line breaks stay.',
            type: 'string',
            maxLength: 2000,
            minLength: 1,
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Response(
    response: 'DeadLink',
    description: "This link doesn't work any more.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
        examples: [
            new OA\Examples(
                example: 'deadLink',
                value: ['type' => 'about:blank', 'title' => "This link doesn't work any more.", 'status' => 400],
            ),
            new OA\Examples(
                example: 'shortPassword',
                value: [
                    'type' => 'about:blank',
                    'title' => 'Some fields need a second look.',
                    'status' => 400,
                    'problems' => [
                        ['field' => 'password', 'code' => 'too_short', 'detail' => 'Use at least 8 characters.'],
                    ],
                ],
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
    response: 'WrongRole',
    description: "Your account can't do that.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'AdminOnly',
    description: "Your account can't do that.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
        examples: [
            new OA\Examples(
                example: 'notAdmin',
                value: ['type' => 'about:blank', 'title' => "Your account can't do that.", 'status' => 403],
            ),
            new OA\Examples(
                example: 'notFromShop',
                value: ['type' => 'about:blank', 'title' => "This request didn't come from the shop.", 'status' => 403],
            ),
        ],
    ),
)]
#[OA\Response(
    response: 'NotFound',
    description: "There's nothing here.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'PositionTaken',
    description: "That position is taken.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Schema(
    schema: 'Cart',
    required: ['lines', 'delivery_cents', 'total_cents'],
    properties: [
        new OA\Property(
            property: 'lines',
            description: 'The lines stand in the order they were added.',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/CartLine'),
            maxItems: 20,
        ),
        new OA\Property(
            property: 'delivery_cents',
            description: 'Whole euro cents. It is 0 for an empty cart.',
            type: 'integer',
            enum: [0, 500],
        ),
        new OA\Property(
            property: 'total_cents',
            description: 'Whole euro cents. Delivery is in it.',
            type: 'integer',
            minimum: 0,
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CartLine',
    required: ['id', 'item', 'text', 'quantity'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'item',
            required: ['id', 'name', 'price_cents'],
            properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(
                    property: 'price_cents',
                    description: "This is today's price of one in whole euro cents.",
                    type: 'integer',
                ),
            ],
            type: 'object',
        ),
        new OA\Property(property: 'text', type: 'string'),
        new OA\Property(property: 'quantity', type: 'integer', maximum: 10, minimum: 1),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CartLineFields',
    required: ['item_id', 'text', 'quantity'],
    properties: [
        new OA\Property(property: 'item_id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'text',
            description: "Latin letters, digits, spaces and . , ' - & ! ? only. Curly apostrophes become straight."
                . ' Trimmed to one line.',
            type: 'string',
            maxLength: 30,
            minLength: 1,
        ),
        new OA\Property(property: 'quantity', type: 'integer', maximum: 10, minimum: 1),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'CartQuantity',
    required: ['quantity'],
    properties: [new OA\Property(property: 'quantity', type: 'integer', maximum: 10, minimum: 1)],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'GuestCart',
    required: ['key', 'lines'],
    properties: [
        new OA\Property(property: 'key', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'lines',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/CartLineFields'),
            maxItems: 20,
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Response(
    response: 'CartProblems',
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
                example: 'full',
                value: ['type' => 'about:blank', 'title' => 'Your cart is full.', 'status' => 400],
            ),
            new OA\Examples(
                example: 'noRoom',
                value: ['type' => 'about:blank', 'title' => "Those lines don't fit in your cart.", 'status' => 400],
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
#[OA\Schema(
    schema: 'Address',
    required: ['name', 'street', 'postal_code', 'city', 'country', 'phone'],
    properties: [
        new OA\Property(
            property: 'name',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 80,
            minLength: 2,
        ),
        new OA\Property(
            property: 'street',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 100,
            minLength: 2,
        ),
        new OA\Property(
            property: 'postal_code',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 12,
            minLength: 2,
        ),
        new OA\Property(
            property: 'city',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 2,
        ),
        new OA\Property(
            property: 'country',
            description: 'Trimmed to one line.',
            type: 'string',
            maxLength: 60,
            minLength: 2,
        ),
        new OA\Property(
            property: 'phone',
            description: 'Digits and spaces only. A + may come first.',
            type: 'string',
            maxLength: 20,
            minLength: 6,
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'CheckoutStarted',
    required: ['order_id', 'payment_url'],
    properties: [
        new OA\Property(property: 'order_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'payment_url', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'MockPayment',
    required: ['id', 'status', 'lines', 'delivery_cents', 'total_cents', 'expires_at'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'expired']),
        new OA\Property(
            property: 'lines',
            type: 'array',
            items: new OA\Items(
                required: ['name', 'text', 'quantity', 'price_cents'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'text', type: 'string'),
                    new OA\Property(property: 'quantity', type: 'integer', maximum: 10, minimum: 1),
                    new OA\Property(property: 'price_cents', type: 'integer'),
                ],
                type: 'object',
            ),
        ),
        new OA\Property(property: 'delivery_cents', type: 'integer'),
        new OA\Property(property: 'total_cents', type: 'integer'),
        new OA\Property(
            property: 'expires_at',
            description: 'A payment after this moment is refused.',
            type: 'string',
            format: 'date-time',
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'OrderLine',
    required: ['name', 'text', 'quantity', 'price_cents'],
    properties: [
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'text', type: 'string'),
        new OA\Property(property: 'quantity', type: 'integer', maximum: 10, minimum: 1),
        new OA\Property(property: 'price_cents', type: 'integer'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Order',
    required: [
        'id', 'status', 'step', 'ended_by', 'created_at', 'lines', 'delivery_cents', 'total_cents', 'payment_url',
    ],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'expired']),
        new OA\Property(
            property: 'step',
            description: 'This is how far a paid order has come. It is null before the first step.',
            type: ['string', 'null'],
            enum: ['making', 'sent', 'delivered', null],
        ),
        new OA\Property(
            property: 'ended_by',
            description: 'This says why an order expired. It is null for any other order and for some older ones.',
            type: ['string', 'null'],
            enum: ['time', 'newer_order', 'no_page', null],
        ),
        new OA\Property(
            property: 'created_at',
            description: 'This is when you checked out.',
            type: 'string',
            format: 'date-time',
        ),
        new OA\Property(
            property: 'lines',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/OrderLine'),
        ),
        new OA\Property(property: 'delivery_cents', type: 'integer'),
        new OA\Property(property: 'total_cents', type: 'integer'),
        new OA\Property(
            property: 'payment_url',
            description: 'A pending test order can be paid here. It is null for any other order.',
            type: ['string', 'null'],
            format: 'uri',
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'OrderList',
    required: ['items'],
    properties: [
        new OA\Property(
            property: 'items',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/Order'),
            maxItems: 50,
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'OrderWithAddress',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/Order'),
        new OA\Schema(
            required: ['address', 'steps'],
            properties: [
                new OA\Property(property: 'address', ref: '#/components/schemas/Address'),
                new OA\Property(
                    property: 'steps',
                    description: 'This is the timeline. The first step comes first.',
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/OrderStep'),
                ),
            ],
            type: 'object',
        ),
    ],
)]
#[OA\Schema(
    schema: 'PaymentResult',
    required: ['status'],
    properties: [new OA\Property(property: 'status', type: 'string', enum: ['paid', 'failed'])],
    type: 'object',
)]
#[OA\Response(
    response: 'CheckoutProblems',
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
                example: 'empty',
                value: ['type' => 'about:blank', 'title' => 'Your cart is empty.', 'status' => 400],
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
#[OA\Schema(
    schema: 'OrderStep',
    required: ['step', 'at'],
    properties: [
        new OA\Property(
            property: 'step',
            type: 'string',
            enum: ['ordered', 'paid', 'declined', 'timed_out', 'replaced', 'no_page', 'making', 'sent', 'delivered'],
        ),
        new OA\Property(property: 'at', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NextStep',
    required: ['step'],
    properties: [
        new OA\Property(
            property: 'step',
            description: 'It has to be the step after the one the order stands at.',
            type: 'string',
            enum: ['making', 'sent', 'delivered'],
        ),
    ],
    type: 'object',
    additionalProperties: false,
)]
#[OA\Schema(
    schema: 'StaffOrder',
    required: ['id', 'customer', 'status', 'step', 'ended_by', 'created_at', 'total_cents'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'customer', description: "This is the account's name.", type: 'string'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'expired']),
        new OA\Property(
            property: 'step',
            description: 'This is how far a paid order has come. It is null before the first step.',
            type: ['string', 'null'],
            enum: ['making', 'sent', 'delivered', null],
        ),
        new OA\Property(
            property: 'ended_by',
            description: 'This says why an order expired. It is null for any other order and for some older ones.',
            type: ['string', 'null'],
            enum: ['time', 'newer_order', 'no_page', null],
        ),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'total_cents', type: 'integer'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'StaffOrderList',
    required: ['items', 'more'],
    properties: [
        new OA\Property(
            property: 'items',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/StaffOrder'),
            maxItems: 50,
        ),
        new OA\Property(property: 'more', description: 'This says whether the list goes on.', type: 'boolean'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'StaffOrderPage',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/StaffOrder'),
        new OA\Schema(
            required: ['delivery_cents', 'next_step', 'lines', 'address', 'steps'],
            properties: [
                new OA\Property(property: 'delivery_cents', type: 'integer'),
                new OA\Property(
                    property: 'next_step',
                    description: 'The order can take this step now. It is null when there is none.',
                    type: ['string', 'null'],
                    enum: ['making', 'sent', 'delivered', null],
                ),
                new OA\Property(
                    property: 'lines',
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/OrderLine'),
                ),
                new OA\Property(property: 'address', ref: '#/components/schemas/Address'),
                new OA\Property(
                    property: 'steps',
                    type: 'array',
                    items: new OA\Items(allOf: [
                        new OA\Schema(ref: '#/components/schemas/OrderStep'),
                        new OA\Schema(
                            required: ['by'],
                            properties: [
                                new OA\Property(
                                    property: 'by',
                                    description: 'This is the name of the person who made the step.'
                                        . ' It is null for a payment, an order\'s end and a deleted person.',
                                    type: ['string', 'null'],
                                ),
                            ],
                            type: 'object',
                        ),
                    ]),
                ),
            ],
            type: 'object',
        ),
    ],
)]
#[OA\Response(
    response: 'StaffOnly',
    description: "Your account can't do that.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
        examples: [
            new OA\Examples(
                example: 'notStaff',
                value: ['type' => 'about:blank', 'title' => "Your account can't do that.", 'status' => 403],
            ),
            new OA\Examples(
                example: 'notFromShop',
                value: ['type' => 'about:blank', 'title' => "This request didn't come from the shop.", 'status' => 403],
            ),
        ],
    ),
)]
#[OA\Response(
    response: 'AnotherStep',
    description: "This order is at another step now.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'PaymentOver',
    description: 'This payment is over.',
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'NoPaymentPage',
    description: "The payment page can't be opened. Try again in a moment.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
#[OA\Response(
    response: 'BadSignature',
    description: "The signature doesn't match.",
    content: new OA\MediaType(
        mediaType: 'application/problem+json',
        schema: new OA\Schema(ref: '#/components/schemas/Problem'),
    ),
)]
final class Spec {}
