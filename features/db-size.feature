# Assumes {DB_NAME} has a database size of around 655,360 bytes.

Feature: Display database size

  @require-mysql-or-mariadb
  Scenario: Display only database size for a WordPress install
    Given a WP install

    When I run `wp db size`
    Then STDOUT should contain:
      """
      {DB_NAME}
      """

    And STDOUT should contain:
      """
      B
      """

  @require-sqlite
  Scenario: Display only database size for a WordPress install
    Given a WP install

    When I run `wp db size`
    Then STDOUT should contain:
      """
      .ht.sqlite
      """

    And STDOUT should contain:
      """
      B
      """

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display only table sizes for a WordPress install
    Given a WP install

    When I run `wp db size --tables`
    Then STDOUT should match /wp_posts\s+\d+ B/

    But STDOUT should not contain:
      """
      {DB_NAME}
      """

  @require-mysql-or-mariadb
  Scenario: Display only database size in a human readable format for a WordPress install
    Given a WP install

    When I run `wp db size --human-readable`
    Then STDOUT should contain:
      """
      {DB_NAME}
      """

    And STDOUT should contain:
      """
      KB
      """

    When I try `wp db size --human-readable --size_format=b`
    Then the return code should not be 0
    And STDERR should contain:
      """
      Cannot use --size_format and --human-readable arguments at the same time.
      """
    And STDOUT should be empty

  @require-sqlite
  Scenario: Display only database size in a human readable format for a WordPress install
    Given a WP install

    When I run `wp db size --human-readable`
    Then STDOUT should contain:
      """
      .ht.sqlite
      """

    And STDOUT should contain:
      """
      KB
      """

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display only table sizes in a human readable format for a WordPress install
    Given a WP install

    When I run `wp db size --tables --human-readable`
    Then STDOUT should contain:
      """
      wp_posts
      """

    And STDOUT should contain:
      """
      KB
      """

    But STDOUT should not contain:
      """
      {DB_NAME}
      """

    When I try `wp db size --tables --human-readable --size_format=b`
    Then the return code should not be 0
    And STDERR should contain:
      """
      Cannot use --size_format and --human-readable arguments at the same time.
      """
    And STDOUT should be empty

  @require-mysql-or-mariadb
  Scenario: Display data and index size of a database for a WordPress install
    Given a WP install

    When I run `wp db size --fields=Name,Data,Index,Size`
    Then STDOUT should match /{DB_NAME}\s+\d+ B\s+\d+ B\s+\d+ B/

    When I run `wp db size --fields=Name,Data,Index,Size --format=csv`
    Then STDOUT should contain:
      """
      Name,Data,Index,Size
      """

  @require-sqlite @skip-windows
  Scenario: Display data and index size of a database for a WordPress install
    Given a WP install

    When I run `wp db size --fields=Name,Data,Index,Size`
    Then STDOUT should match /\.ht\.sqlite(\.php)?\s+\d+ B\s+\d+ B\s+\d+ B/

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display data and index size of each table for a WordPress install
    Given a WP install

    When I run `wp db size --tables --fields=Name,Data,Index,Size`
    Then STDOUT should match /wp_posts\s+\d+ B\s+\d+ B\s+\d+ B/

    When I run `wp db size --tables --fields=Name,Index --human-readable`
    Then STDOUT should match /wp_posts\s+[\d.]+ (B|KB)/
    But STDOUT should not contain:
      """
      Size
      """

  Scenario: Display only database size in bytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=b`
    Then STDOUT should be a number

  Scenario: Display only database size in kilobytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=kb`
    Then STDOUT should be a number

  Scenario: Display only database size in megabytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=mb`
    Then STDOUT should be a number

  Scenario: Display only database size in gigabytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=gb`
    Then STDOUT should be a number

  Scenario: Display only database size in terabytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=tb`
    Then STDOUT should be a number

  Scenario: Display only database size in Kibibytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=KB`
    Then STDOUT should be a number

  Scenario: Display only database size in Mebibytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=MB`
    Then STDOUT should be a number

  Scenario: Display only database size in Gibibytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=GB`
    Then STDOUT should be a number

  Scenario: Display only database size in Tebibytes for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=TB`
    Then STDOUT should be a number

  Scenario: Display only database size in megabytes with specific precision for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=mb --decimals=0`
    Then STDOUT should not contain:
      """
      .
      """

    And STDOUT should not contain:
      """
      MB
      """

    When I run `wp db size --size_format=mb --decimals=1`
    Then STDOUT should contain:
      """
      .
      """

    And STDOUT should not contain:
      """
      MB
      """

  @require-mysql-or-mariadb
  Scenario: Display database size in a human readable format with specific precision for a WordPress install
    Given a WP install

    When I run `wp db size --human-readable`
    Then STDOUT should match /\d+\.\d+ (KB|MB)/

    When I run `wp db size --human-readable --decimals=0`
    Then STDOUT should match /\d+ (KB|MB)/
    And STDOUT should not match /\d+\.\d+ (KB|MB)/

  @require-mysql-or-mariadb
  Scenario: Display database size in bytes with specific format for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=b --format=csv`
    Then STDOUT should contain:
      """
      Name,Size
      {DB_NAME},"
      """

    But STDOUT should not be a number

    When I run `wp db size --size_format=b --format=json`
    Then STDOUT should contain:
      """
      [{"Name":"{DB_NAME}","Size":"
      """

    But STDOUT should not be a number

  @require-sqlite
  Scenario: Display database size in bytes with specific format for a WordPress install
    Given a WP install

    When I run `wp db size --size_format=b --format=csv`
    Then STDOUT should match /Name,Size\n\.ht\.sqlite(\.php)?,"/

    But STDOUT should not be a number

    When I run `wp db size --size_format=b --format=json`
    Then STDOUT should match /^\[\{"Name":"\.ht\.sqlite(\.php)?","Size":"/

    But STDOUT should not be a number

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display all table sizes for a WordPress install
    Given a WP install

    When I run `wp db size --all-tables --size_format=kb`
    Then STDOUT should contain:
      """
      wp_posts
      """

    And STDOUT should contain:
      """
      KB
      """

    When I run `wp db size --all-tables-with-prefix --size_format=kb`
    Then STDOUT should contain:
      """
      wp_posts
      """

    And STDOUT should contain:
      """
      KB
      """

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display ordered table names for a WordPress install
    Given a WP install

    When I run `wp db size --tables --order=asc --format=json`
    Then STDOUT should contain:
      """
      [{"Name":"wp_commentmeta",
      """

    When I run `wp db size --tables --order=desc --format=json`
    Then STDOUT should contain:
      """
      [{"Name":"wp_users",
      """

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display ordered table sizes for a WordPress install
    Given a WP install
    And a generate-posts.php file:
      """
      <?php
      $wpcli_db_content = str_repeat( 'a', 4096 );
      for ( $wpcli_db_i = 0; $wpcli_db_i < 150; $wpcli_db_i++ ) {
          wp_insert_post(
              array(
                  'post_title'   => "Post {$wpcli_db_i}",
                  'post_content' => $wpcli_db_content,
                  'post_status'  => 'draft',
                  'post_type'    => 'page',
              )
          );
      }
      """
    And I run `wp eval-file generate-posts.php`
    And I run `wp db query "ANALYZE TABLE wp_posts"`

    When I run `wp db size --tables --order=desc --orderby=size --format=json`
    Then STDOUT should contain:
      """
      [{"Name":"wp_posts",
      """

    When I run `wp db size --tables --order=asc --orderby=size --format=json`
    Then STDOUT should not contain:
      """
      [{"Name":"wp_posts",
      """

  # On CI, SQLite on Windows is missing the dbstat extension.
  @skip-windows
  Scenario: Display ordered table sizes for a WordPress install
    Given a WP install

    When I run `wp db size --tables --all-tables --orderby=size --order=desc --size_format=mb`
    Then STDOUT should contain:
      """
      wp_posts
      """
