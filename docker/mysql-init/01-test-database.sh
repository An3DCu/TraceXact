#!/bin/bash
# MySQL's start script runs this on the first start with an empty volume.
# It makes the test database and lets the app account use it. The tests never touch tracexact.
set -e
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=socket -uroot <<EOSQL
CREATE DATABASE IF NOT EXISTS tracexact_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON tracexact_test.* TO '${MYSQL_USER}'@'%';
EOSQL
