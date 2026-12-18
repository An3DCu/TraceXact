-- These tables hold the shop's content. The admin changes it through the admin routes.
-- The seed below runs once.
-- Every text column counts characters. The routes check the same limits before a write.

-- This table holds the nine ready-made items. Position fixes their order.
-- Only name, description and price change.
CREATE TABLE catalog_items (
    id          BINARY(16)                      NOT NULL,
    position    TINYINT UNSIGNED                NOT NULL,
    name        VARCHAR(40)                     NOT NULL,
    material    ENUM('wood', 'glass', 'metal')  NOT NULL,
    price_cents INT UNSIGNED                    NOT NULL,
    description VARCHAR(400)                    NOT NULL,
    updated_at  DATETIME(3)                     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY catalog_items_position (position),
    CONSTRAINT catalog_items_price CHECK (price_cents BETWEEN 1 AND 100000)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds work from the bench. The seed adds none. Two pieces can't share a position.
CREATE TABLE portfolio_pieces (
    id          BINARY(16)        NOT NULL,
    position    SMALLINT UNSIGNED NOT NULL,
    title       VARCHAR(60)       NOT NULL,
    description VARCHAR(400)      NOT NULL,
    created_at  DATETIME(3)       NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at  DATETIME(3)       NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY portfolio_pieces_position (position),
    CONSTRAINT portfolio_pieces_position_range CHECK (position BETWEEN 1 AND 999)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds the made-up staff on the Team page. Two members can't share a position.
CREATE TABLE staff_members (
    id          BINARY(16)        NOT NULL,
    position    SMALLINT UNSIGNED NOT NULL,
    name        VARCHAR(60)       NOT NULL,
    job         VARCHAR(40)       NOT NULL,
    about       VARCHAR(300)      NOT NULL,
    created_at  DATETIME(3)       NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at  DATETIME(3)       NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY staff_members_position (position),
    CONSTRAINT staff_members_position_range CHECK (position BETWEEN 1 AND 999)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds the About page's text. It only ever holds the row with id 1.
CREATE TABLE about_text (
    id         TINYINT UNSIGNED NOT NULL,
    text       VARCHAR(2000)    NOT NULL,
    updated_at DATETIME(3)      NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    CONSTRAINT about_text_one_row CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This section seeds the content. The ids are fixed. A shared item address then keeps working
-- after a reset.
INSERT INTO catalog_items (id, position, name, material, price_cents, description) VALUES
    (X'01a27b6fed017e3bb15b842ca7b32ff6', 1, 'Coaster', 'wood', 1200, 'It''s oak, 10 cm across. Your line goes across the middle.'),
    (X'01a27b6fed0371bfb6a3e7a9b29880d0', 2, 'Cutting board', 'wood', 3400, 'It''s beech, 30 by 20 cm. Your line runs along the bottom edge.'),
    (X'01a27b6fed057d54896e21cf4715ded9', 3, 'Door sign', 'wood', 2900, 'It''s walnut, 25 by 8 cm. Two holes take the screws. Your line is the sign.'),
    (X'01a27b6fed077969a06750e1378f4929', 4, 'Tumbler', 'glass', 1800, 'It''s clear glass and holds 300 ml. Your line wraps once around the side.'),
    (X'01a27b6fed097549befb5741367a41f6', 5, 'Wine glass', 'glass', 2200, 'It''s clear glass on a stem and holds 350 ml. Your line sits on the bowl.'),
    (X'01a27b6fed0b784e8e15cfac8e70aa96', 6, 'Award', 'glass', 4500, 'It''s a block of thick glass on a black base, 15 cm tall. Your line is the award''s name.'),
    (X'01a27b6fed0e77bbaa87d47f5ade21cd', 7, 'Keyring', 'metal', 900, 'It''s brushed steel, 5 cm long. Your line goes on one side.'),
    (X'01a27b6fed107399ba7d340329c2d7a1', 8, 'Plaque', 'metal', 3900, 'It''s brass, 20 by 15 cm. A hook on the back holds it on the wall. Your line goes in the middle.'),
    (X'01a27b6fed1270539cb1277285a81662', 9, 'Business card', 'metal', 1500, 'It''s black anodized aluminum the size of a card. Your line is the name on it.');

INSERT INTO staff_members (id, position, name, job, about) VALUES
    (X'01a27b6fed147f7187052d4698af3b95', 1, 'Mara Kovač', 'Owner', 'Mara started the shop with one laser in a garage. She still runs every first test cut.'),
    (X'01a27b6fed167d5aa2e2aa8dbbca1ad4', 2, 'Dino Hadžić', 'Designer', 'Dino turns a customer''s sketch into a clean line. He cares most about the small letters.'),
    (X'01a27b6fed1874e79fca41b09f93f84d', 3, 'Lea Marić', 'Glass and metal', 'Lea knows how each material takes the beam. She sets the power for every order.'),
    (X'01a27b6fed1a735ba0e84ef5cdc7cb1a', 4, 'Tarik Begić', 'Orders', 'Tarik packs every piece and answers every question. He knows where each order is.');

INSERT INTO about_text (id, text) VALUES
    (1, 'TraceXact engraves wood, glass and metal to order. Each piece takes a line of your own. Ordering, quotes for your own design and order tracking come in later versions. The shop and its staff are made up. This site is a portfolio project.');
