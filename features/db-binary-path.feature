Feature: Run database commands when the client binaries live in a path with spaces

  # Since the db commands resolve the full path to the client binaries, that path
  # must be quoted before it ends up in a shell command, see wp-cli/db-command#363.
  @require-mysql-or-mariadb
  Scenario: Database commands work when the client binaries are in a directory with spaces
    Given a WP install
    And a link-binaries.sh file:
      """
      #!/bin/sh
      mkdir -p "bin with spaces"
      for bin in mysql mariadb mysqldump mariadb-dump mysqlcheck mariadb-check; do
        path=$(command -v "$bin") && ln -s "$path" "bin with spaces/$bin"
      done
      exit 0
      """

    When I run `sh link-binaries.sh`
    And I try `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db query "SELECT COUNT(ID) FROM wp_users;" --skip-column-names --debug`
    Then the return code should be 0
    And STDOUT should be:
      """
      1
      """
    And STDERR should match #Debug \(db\): Running shell command: '/([^/]+/)+bin with spaces/(mysql|mariadb)' --no-defaults --no-auto-rehash#

    When I run `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db status`
    Then STDOUT should contain:
      """
      Check Status:      OK
      """
    And STDOUT should not contain:
      """
      Could not query the database
      """

    When I try `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db check --debug`
    Then the return code should be 0
    And STDOUT should contain:
      """
      Success: Database checked.
      """
    And STDERR should match #Debug \(db\): Running shell command: '/([^/]+/)+bin with spaces/(mysqlcheck|mariadb-check)' --no-defaults#

    When I run `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db optimize`
    Then STDOUT should contain:
      """
      Success: Database optimized.
      """

    When I run `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db repair`
    Then STDOUT should contain:
      """
      Success: Database repaired.
      """

    When I try `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db export wp_cli_test.sql --debug`
    Then the return code should be 0
    And the wp_cli_test.sql file should exist
    And STDERR should match #Debug \(db\): Running initial shell command: '/([^/]+/)+bin with spaces/(mysqldump|mariadb-dump)' --no-defaults#

    When I run `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db import wp_cli_test.sql`
    Then STDOUT should contain:
      """
      Success: Imported from 'wp_cli_test.sql'.
      """

    When I run `env PATH="{RUN_DIR}/bin with spaces:$PATH" wp db reset --yes`
    Then STDOUT should contain:
      """
      Success: Database reset.
      """
