-- This gives the about page the words for a shop that sells. A text the admin changed stays.
UPDATE about_text
SET text = 'TraceXact engraves wood, glass and metal to order. Each piece takes a line of your own. You can buy one through a test checkout. No money moves. Quotes for your own design and order tracking come in later versions. The shop and its staff are made up. This site is a portfolio project.'
WHERE text = 'TraceXact engraves wood, glass and metal to order. Each piece takes a line of your own. Ordering, quotes for your own design and order tracking come in later versions. The shop and its staff are made up. This site is a portfolio project.' COLLATE utf8mb4_bin;
