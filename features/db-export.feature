Feature: Export a WordPress database

  Scenario: Database exports with random hash applied
    Given a WP install

    When I run `wp db export --porcelain`
    Then STDOUT should contain:
      """
      {DB_NAME}-
      """
    And the {DB_NAME}.sql file should not exist

  Scenario: Database export to a specified file path
    Given a WP install

    When I run `wp db export {DB_NAME}.sql --porcelain`
    Then STDOUT should contain:
      """
      {DB_NAME}.sql
      """
    And the {DB_NAME}.sql file should exist

  @skip-sqlite
  Scenario: Exclude tables when exporting the database
    Given a WP install

    When I try `wp db export {DB_NAME}.sql --exclude_tables=wp_users --porcelain`
    Then the {DB_NAME}.sql file should exist
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_users["`]?/
    And the contents of the {DB_NAME}.sql file should match /CREATE TABLE ["`]?wp_options["`]?/

  @skip-sqlite
  Scenario: Include only specific tables when exporting the database
    Given a WP install

    When I try `wp db export {DB_NAME}.sql --tables=wp_users --porcelain`
    Then the {DB_NAME}.sql file should exist
    And the contents of the {DB_NAME}.sql file should match /CREATE TABLE ["`]?wp_users["`]?/
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_posts["`]?/
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_options["`]?/

  @require-sqlite
  Scenario: Exclude tables when exporting the database
    Given a WP install

    When I try `wp db export {DB_NAME}.sql --exclude_tables=wp_users --porcelain`
    Then the {DB_NAME}.sql file should exist
    And the contents of the {DB_NAME}.sql file should not match /_mysql_data_types_cache/
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_users["`]?/
    And the contents of the {DB_NAME}.sql file should match /CREATE TABLE ["`]?wp_options["`]?/

  @require-sqlite
  Scenario: Include only specific tables when exporting the database
    Given a WP install

    When I try `wp db export {DB_NAME}.sql --tables=wp_users --porcelain`
    Then the {DB_NAME}.sql file should exist
    And the contents of the {DB_NAME}.sql file should not match /_mysql_data_types_cache/
    And the contents of the {DB_NAME}.sql file should match /CREATE TABLE ["`]?wp_users["`]?/
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_posts["`]?/
    And the contents of the {DB_NAME}.sql file should not match /CREATE TABLE ["`]?wp_options["`]?/

  @require-sqlite
  Scenario: Export database to STDOUT
    Given a WP install

    When I run `wp db export -`
    Then STDOUT should contain:
      """
      PRAGMA foreign_keys=OFF
      """

  # Support depends on the dump client, not the server (e.g. mariadb-dump works against a MySQL server),
  # so fake a dump client without --ignore-table-data, like MySQL's mysqldump. It dumps the structure
  # of the tables in a second pass, which the fake client marks in its output.
  @skip-sqlite
  Scenario: Exclude data of certain tables with a dump client that does not support it
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """
    And a fake-bin/mariadb-dump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users,wp_options,wp_missing`
    Then STDOUT should contain:
      """
      Success: Exported to 'wp_cli_test.sql'.
      """
    And the wp_cli_test.sql file should contain:
      """
      -- data pass
      """
    And the wp_cli_test.sql file should contain:
      """
      -- structure pass
      """
    And the contents of the dump-calls.log file should match /--no-data --tables wp_users wp_options/
    And the contents of the dump-calls.log file should not match /--tables .*wp_missing/
    And the contents of the dump-calls.log file should match /--ignore-table \S*\.wp_users --ignore-table \S*\.wp_options/

  @skip-sqlite
  Scenario: Exclude data of certain tables to STDOUT with a dump client that does not support it
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """
    And a fake-bin/mariadb-dump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export - --exclude_tables_data=wp_users`
    Then STDOUT should contain:
      """
      -- data pass
      """
    And STDOUT should contain:
      """
      -- structure pass
      """

  @skip-sqlite
  Scenario: Exclude data of certain tables with --no-data or --no-create-info needs no separate dump
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """
    And a fake-bin/mariadb-dump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --no-data --exclude_tables_data=wp_users`
    Then the contents of the dump-calls.log file should not match /--ignore-table/
    And the contents of the dump-calls.log file should not match /--tables/

    When I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --no-create-info --exclude_tables_data=wp_users`
    Then the contents of the dump-calls.log file should match /--ignore-table \S*\.wp_users/
    And the contents of the dump-calls.log file should not match /--tables/

  @skip-sqlite
  Scenario: Exclude data of certain tables combined with other options of the dump client
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        --help) echo "  --ignore-table=name Do not dump the specified table."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      for arg in "$@"; do
        case "$arg" in
          --result-file=*) result_file=$(echo "$arg" | sed 's/^--result-file=//') ;;
        esac
      done
      case " $* " in
        *" --no-data "*) output="-- structure pass" ;;
        *) output="-- data pass" ;;
      esac
      case " $* " in
        *" --set-gtid-purged=ON "*) output=$(printf "SET @@GLOBAL.GTID_PURGED=/*!80000 '+'*/ 'a:1-2,\nb:1-3';\n%s" "$output") ;;
      esac
      if [ -n "$result_file" ]; then echo "$output" > "$result_file"; else echo "$output"; fi
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump`
    And I run `cp fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users --databases --set-gtid-purged=ON`
    Then the contents of the dump-calls.log file should not match /--no-data .*--databases/
    And the contents of the dump-calls.log file should match /--ignore-table \S*\.wp_users .*--databases/
    And the wp_cli_test.sql file should contain:
      """
      -- structure pass
      """

    # The GTIDs can be set only once.
    When I run `grep -c -e GTID_PURGED -e b:1-3 wp_cli_test.sql`
    Then STDOUT should be:
      """
      2
      """

    When I try `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.xml --exclude_tables_data=wp_users --xml`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: The --exclude_tables_data option cannot be combined with --xml
      """
    And the wp_cli_test.xml file should not exist

    # The tables are looked up with the connection options of the export.
    When I run `wp config set DB_PASSWORD wrong-password`
    And I try `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users,wp_missing --dbpass={DB_PASSWORD}`
    Then the return code should be 0
    And the contents of the dump-calls.log file should not match /--tables .*wp_missing/

  # The real option is tested with MariaDB below.
  @skip-sqlite
  Scenario: Exclude data of certain tables with a dump client that supports it
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case " $* " in
        *" --version "*) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
        *" --help "*) echo "  --ignore-table-data=name Do not dump the specified table data."; exit 0 ;;
      esac
      echo "$@" >> dump-calls.log
      """

    When I run `chmod +x fake-bin/mysqldump`
    And I run `cp fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users,wp_options`
    Then the contents of the dump-calls.log file should match /--ignore-table-data \S*\.wp_users --ignore-table-data \S*\.wp_options/
    And the contents of the dump-calls.log file should not match /--no-data/

  @skip-sqlite
  Scenario: Adding the structure of tables without their data to the export fails
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case " $* " in
        *" --version "*) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)" ;;
        *" --help "*) echo "  --ignore-table=name Do not dump the specified table." ;;
        *" --no-data "*) echo "-- structure pass" ;;
        *) mkdir wp_cli_test.sql ;;
      esac
      """

    When I run `chmod +x fake-bin/mysqldump`
    And I run `cp fake-bin/mysqldump fake-bin/mariadb-dump`
    And I try `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users`
    Then the return code should be 1
    And STDOUT should not contain:
      """
      Success:
      """
    And STDERR should contain:
      """
      Error: Could not add the table structures to 'wp_cli_test.sql'.
      """

  @skip-sqlite
  Scenario: Exclude data of certain tables when the tables cannot be listed
    Given a WP install
    And a fake-bin/mysql file:
      """
      #!/bin/sh
      case " $* " in
        *" --version "*) echo "mysql  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"; exit 0 ;;
      esac
      echo "ERROR 1045 (28000): Access denied" >&2
      exit 1
      """
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)"
      """

    When I run `chmod +x fake-bin/mysql fake-bin/mysqldump`
    And I run `cp fake-bin/mysql fake-bin/mariadb`
    And I run `cp fake-bin/mysqldump fake-bin/mariadb-dump`
    And I try `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Could not list the tables for --exclude_tables_data: ERROR 1045 (28000): Access denied
      """
    And the wp_cli_test.sql file should not exist

  @skip-sqlite
  Scenario: Import an export without the data of a table that is used by a view
    Given a WP install
    And I run `wp db query "CREATE VIEW wp_a_user_view AS SELECT ID FROM wp_users"`

    When I run `wp db export wp_cli_test.sql --exclude_tables_data=wp_users,wp_usermeta`
    And I run `wp db reset --yes`
    And I run `wp db import wp_cli_test.sql`
    And I run `wp db query "SELECT CONCAT( 'users:', COUNT(*) ) FROM wp_a_user_view" --skip-column-names`
    Then STDOUT should contain:
      """
      users:0
      """

    When I run `wp db query "SELECT CONCAT( 'posts:', COUNT(*) > 0 ) FROM wp_posts" --skip-column-names`
    Then STDOUT should contain:
      """
      posts:1
      """

  @skip-sqlite
  Scenario: Exporting the structure of tables without their data fails
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case " $* " in
        *" --version "*) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)" ;;
        *" --help "*) echo "  --ignore-table=name Do not dump the specified table." ;;
        *" --no-data "*) echo "mysqldump: Got error: 1045: Access denied" >&2; exit 2 ;;
      esac
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump`
    And I run `cp fake-bin/mysqldump fake-bin/mariadb-dump`
    And I try `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --exclude_tables_data=wp_users`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Could not export the structure of the tables listed in --exclude_tables_data: mysqldump: Got error: 1045: Access denied
      """
    And the wp_cli_test.sql file should not exist

  # On GTID-enabled servers mysqldump writes SET @@GLOBAL.GTID_PURGED into the
  # dump, which then cannot be imported back (ERROR 3546/1227). Export turns
  # GTIDs off by default when the dump client supports --set-gtid-purged.
  @skip-sqlite
  @skip-windows
  Scenario: Export disables GTID purged statements by default
    Given a WP install
    And a fake-bin/mysqldump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)" ;;
        --help) echo "  --set-gtid-purged[=name]  Add 'SET @@GLOBAL.GTID_PURGED' to the output." ;;
        *) echo "$@" > mysqldump-args.txt ;;
      esac
      exit 0
      """
    And a fake-bin/mariadb-dump file:
      """
      #!/bin/sh
      case "$1" in
        --version) echo "mysqldump  Ver 8.0.40 for Linux on x86_64 (MySQL Community Server - GPL)" ;;
        --help) echo "  --set-gtid-purged[=name]  Add 'SET @@GLOBAL.GTID_PURGED' to the output." ;;
        *) echo "$@" > mysqldump-args.txt ;;
      esac
      exit 0
      """

    When I run `chmod +x fake-bin/mysqldump fake-bin/mariadb-dump`
    And I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql`
    Then the mysqldump-args.txt file should contain:
      """
      --set-gtid-purged=OFF
      """

    # An explicit --set-gtid-purged value is respected, not overridden.
    When I run `env PATH={RUN_DIR}/fake-bin:$PATH wp db export wp_cli_test.sql --set-gtid-purged=ON`
    Then the mysqldump-args.txt file should contain:
      """
      --set-gtid-purged=ON
      """
    And the mysqldump-args.txt file should not contain:
      """
      --set-gtid-purged=OFF
      """

  # Only the MariaDB dump client supports --ignore-table-data.
  @require-mariadb
  Scenario: Exclude data of certain tables when exporting the database
    Given a WP install

    When I run `wp db export wp_cli_test.sql --exclude_tables_data=wp_users,wp_options --porcelain`
    Then the wp_cli_test.sql file should exist
    And the wp_cli_test.sql file should contain:
      """
      CREATE TABLE `wp_users`
      """
    And the wp_cli_test.sql file should contain:
      """
      CREATE TABLE `wp_options`
      """
    And the wp_cli_test.sql file should contain:
      """
      INSERT INTO `wp_posts`
      """
    And the wp_cli_test.sql file should not contain:
      """
      INSERT INTO `wp_users`
      """
    And the wp_cli_test.sql file should not contain:
      """
      INSERT INTO `wp_options`
      """

  @skip-sqlite
  Scenario: Exclude data of certain tables cannot be combined with --tables
    Given a WP install

    When I try `wp db export wp_cli_test.sql --tables=wp_users,wp_posts --exclude_tables_data=wp_users`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: The --exclude_tables_data option cannot be combined with --tables.
      """

  @require-sqlite
  Scenario: Exclude data of certain tables when exporting a SQLite database
    Given a WP install

    When I run `wp db export wp_cli_test.sql --exclude_tables_data=wp_users --porcelain`
    Then the contents of the wp_cli_test.sql file should match /CREATE TABLE [`"]?wp_users[`"]?/
    And the contents of the wp_cli_test.sql file should match /INSERT INTO [`"]?wp_posts[`"]?/
    And the contents of the wp_cli_test.sql file should not match /INSERT INTO [`"]?wp_users[`"]?/

  @skip-sqlite
  Scenario: Export database to STDOUT
    Given a WP install

    When I run `wp db export -`
    Then STDOUT should contain:
      """
      -- Dump completed on
      """
  @skip-sqlite
  Scenario: Export database with mysql defaults to STDOUT
    Given a WP install

    When I run `wp db export --defaults -`
    Then STDOUT should contain:
      """
      -- Dump completed on
      """

  @skip-sqlite
  Scenario: Export database with mysql --no-defaults to STDOUT
    Given a WP install

    When I run `wp db export --no-defaults -`
    Then STDOUT should contain:
      """
      -- Dump completed on
      """

  @skip-sqlite
  Scenario: Export database with passed-in options
    Given a WP install

    When I run `wp db export - --dbpass=password1 --skip-comments`
    Then STDOUT should not contain:
      """
      -- Table structure
      """

    When I try `wp db export - --dbpass=no_such_pass`
    Then the return code should not be 0
    And STDERR should contain:
      """
      Access denied
      """
    And STDOUT should be empty

  @require-sqlite
  Scenario: Export database with passed-in options
    Given a WP install

    When I run `wp db export - --skip-comments`
    Then STDOUT should not contain:
      """
      -- Table structure
      """

    # dbpass has no effect on SQLite
    When I try `wp db export - --dbpass=no_such_pass`
    Then the return code should be 0
    And STDERR should not contain:
      """
      Access denied
      """

  @skip-sqlite
  Scenario: MySQL defaults are available as appropriate with --defaults flag
    Given a WP install

    When I try `wp db export --defaults --debug`
    Then STDERR should match #Debug \(db\): Running initial shell command: '/([^/]+/)+(mysqldump|mariadb-dump)'#

    When I try `wp db export --debug`
    Then STDERR should match #Debug \(db\): Running initial shell command: '/([^/]+/)+(mysqldump|mariadb-dump)' --no-defaults#

    When I try `wp db export --no-defaults --debug`
    Then STDERR should match #Debug \(db\): Running initial shell command: '/([^/]+/)+(mysqldump|mariadb-dump)' --no-defaults#

  @skip-sqlite
  @skip-windows
  Scenario: Export database when PHP exec() is disabled
    Given a WP install

    When I try `{INVOKE_WP_CLI_WITH_PHP_ARGS--ddisable_functions=exec} db export {DB_NAME}.sql --porcelain`
    Then the return code should be 0
    And STDOUT should contain:
      """
      {DB_NAME}.sql
      """
    And the {DB_NAME}.sql file should exist
