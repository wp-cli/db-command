<?php

use WP_CLI\Formatter;
use WP_CLI\Process;
use WP_CLI\Utils;
use cli\table\Column;

require_once __DIR__ . '/DB_Command_SQLite.php';

/**
 * Performs basic database operations using credentials stored in wp-config.php.
 *
 * ## EXAMPLES
 *
 *     # Create a new database.
 *     $ wp db create
 *     Success: Database created.
 *
 *     # Drop an existing database.
 *     $ wp db drop --yes
 *     Success: Database dropped.
 *
 *     # Reset the current database.
 *     $ wp db reset --yes
 *     Success: Database reset.
 *
 *     # Execute a SQL query stored in a file.
 *     $ wp db query < debug.sql
 *
 * @when after_wp_config_load
 */
class DB_Command extends WP_CLI_Command {

	use DB_Command_SQLite;

	/**
	 * Legacy UTF-8 encoding for MySQL.
	 *
	 * @var string
	 */
	const ENCODING_UTF8 = 'utf8';

	/**
	 * Standards-compliant UTF-8 encoding for MySQL.
	 *
	 * @var string
	 */
	const ENCODING_UTF8MB4 = 'utf8mb4';

	/**
	 * A list of incompatible SQL modes.
	 *
	 * Copied over from WordPress Core code.
	 * @see https://github.com/WordPress/wordpress-develop/blob/5.4.0/src/wp-includes/wp-db.php#L559-L572
	 *
	 * @var string[] Array of SQL mode names that are incompatible with WordPress.
	 */
	protected $sql_incompatible_modes = [
		'NO_ZERO_DATE',
		'ONLY_FULL_GROUP_BY',
		'STRICT_TRANS_TABLES',
		'STRICT_ALL_TABLES',
		'TRADITIONAL',
		'ANSI',
	];

	/**
	 * Creates a new database.
	 *
	 * Runs `CREATE_DATABASE` SQL statement using `DB_HOST`, `DB_NAME`,
	 * `DB_USER` and `DB_PASSWORD` database credentials specified in
	 * wp-config.php. Requires MySQL/MariaDB client binaries to be available.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db create
	 *     Success: Database created.
	 */
	public function create( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			$this->sqlite_create();
			return;
		}

		$this->run_query( self::get_create_query(), $assoc_args );

		WP_CLI::success( 'Database created.' );
	}

	/**
	 * Deletes the existing database.
	 *
	 * Runs `DROP_DATABASE` SQL statement using `DB_HOST`, `DB_NAME`,
	 * `DB_USER` and `DB_PASSWORD` database credentials specified in
	 * wp-config.php. Requires MySQL/MariaDB client binaries to be available.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db drop --yes
	 *     Success: Database dropped.
	 */
	public function drop( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			$db_path = $this->get_sqlite_db_path();
			WP_CLI::confirm( "Are you sure you want to drop the SQLite database at '{$db_path}'?", $assoc_args );
			$this->sqlite_drop();
			return;
		}

		WP_CLI::confirm( "Are you sure you want to drop the '" . DB_NAME . "' database?", $assoc_args );

		$this->run_query( sprintf( 'DROP DATABASE `%s`', DB_NAME ), $assoc_args );

		WP_CLI::success( 'Database dropped.' );
	}

	/**
	 * Removes all tables from the database.
	 *
	 * Runs `DROP_DATABASE` and `CREATE_DATABASE` SQL statements using
	 * `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` database credentials
	 * specified in wp-config.php. Requires MySQL/MariaDB client binaries to be available.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db reset --yes
	 *     Success: Database reset.
	 */
	public function reset( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			$db_path = $this->get_sqlite_db_path();
			WP_CLI::confirm( "Are you sure you want to reset the SQLite database at '{$db_path}'?", $assoc_args );
			$this->sqlite_reset();
			return;
		}

		WP_CLI::confirm( "Are you sure you want to reset the '" . DB_NAME . "' database?", $assoc_args );

		$this->run_query( sprintf( 'DROP DATABASE IF EXISTS `%s`', DB_NAME ), $assoc_args );
		$this->run_query( self::get_create_query(), $assoc_args );

		WP_CLI::success( 'Database reset.' );
	}

	/**
	 * Removes all tables with `$table_prefix` from the database.
	 *
	 * Runs `DROP_TABLE` for each table that has a `$table_prefix` as specified
	 * in wp-config.php.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     # Delete all tables that match the current site prefix.
	 *     $ wp db clean --yes
	 *     Success: Tables dropped.
	 *
	 * @when after_wp_load
	 */
	public function clean( $_, $assoc_args ) {
		global $wpdb;

		WP_CLI::confirm(
			sprintf(
				"Are you sure you want to drop all the tables on '%s' that use the current site's database prefix ('%s')?",
				DB_NAME,
				$wpdb->get_blog_prefix()
			),
			$assoc_args
		);

		$tables = Utils\wp_get_table_names(
			[],
			[ 'all-tables-with-prefix' => true ]
		);

		foreach ( $tables as $table ) {
			$this->run_query(
				sprintf(
					'DROP TABLE IF EXISTS `%s`.`%s`',
					DB_NAME,
					$table
				),
				$assoc_args
			);
		}

		WP_CLI::success( 'Tables dropped.' );
	}

	/**
	 * Checks the current status of the database.
	 *
	 * Runs `mysqlcheck` utility with `--check` using `DB_HOST`,
	 * `DB_NAME`, `DB_USER` and `DB_PASSWORD` database credentials
	 * specified in wp-config.php. Requires `mysqlcheck` or `mariadb-check` client binary.
	 *
	 * [See docs](http://dev.mysql.com/doc/refman/5.7/en/check-table.html)
	 * for more details on the `CHECK TABLE` statement.
	 *
	 * This command does not check whether WordPress is installed;
	 * to do that run `wp core is-installed`.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysqlcheck. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysqlcheck. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysqlcheck. [Refer to mysqlcheck docs](https://dev.mysql.com/doc/en/mysqlcheck.html).
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db check
	 *     Success: Database checked.
	 */
	public function check( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			WP_CLI::warning( 'Database check is not supported for SQLite databases.' );
			return;
		}

		$check_command = Utils\get_sql_check_command();
		if ( '' === $check_command ) {
			WP_CLI::error( 'The mysqlcheck or mariadb-check binary is not available.' );
		}

		// Escape the binary path too, as it may contain spaces (e.g. `C:\Program Files\...`).
		$command = Utils\esc_cmd( '%s' . $this->get_defaults_flag_string( $assoc_args ) . ' %s', $check_command, DB_NAME );
		WP_CLI::debug( "Running shell command: {$command}", 'db' );

		$assoc_args['check'] = true;

		// Pass --silent to mysqlcheck when in quiet mode.
		if ( WP_CLI::get_config( 'quiet' ) ) {
			$assoc_args['silent'] = true;
		}

		self::run(
			$command,
			$assoc_args
		);

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );
		WP_CLI::success( 'Database checked.' );
	}

	/**
	 * Optimizes the database.
	 *
	 * Runs `mysqlcheck` utility with `--optimize=true` using `DB_HOST`,
	 * `DB_NAME`, `DB_USER` and `DB_PASSWORD` database credentials
	 * specified in wp-config.php. Requires `mysqlcheck` or `mariadb-check` client binary.
	 *
	 * [See docs](http://dev.mysql.com/doc/refman/5.7/en/optimize-table.html)
	 * for more details on the `OPTIMIZE TABLE` statement.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysqlcheck. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysqlcheck. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysqlcheck. [Refer to mysqlcheck docs](https://dev.mysql.com/doc/en/mysqlcheck.html).
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db optimize
	 *     Success: Database optimized.
	 */
	public function optimize( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			WP_CLI::warning( 'Database optimization is not supported for SQLite databases. SQLite automatically optimizes on VACUUM.' );
			return;
		}

		$check_command = Utils\get_sql_check_command();
		if ( '' === $check_command ) {
			WP_CLI::error( 'The mysqlcheck or mariadb-check binary is not available.' );
		}

		// Escape the binary path too, as it may contain spaces (e.g. `C:\Program Files\...`).
		$command = Utils\esc_cmd( '%s' . $this->get_defaults_flag_string( $assoc_args ) . ' %s', $check_command, DB_NAME );
		WP_CLI::debug( "Running shell command: {$command}", 'db' );

		$assoc_args['optimize'] = true;

		// Pass --silent to mysqlcheck when in quiet mode.
		if ( WP_CLI::get_config( 'quiet' ) ) {
			$assoc_args['silent'] = true;
		}

		self::run(
			$command,
			$assoc_args
		);

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );
		WP_CLI::success( 'Database optimized.' );
	}

	/**
	 * Repairs the database.
	 *
	 * Runs `mysqlcheck` utility with `--repair=true` using `DB_HOST`,
	 * `DB_NAME`, `DB_USER` and `DB_PASSWORD` database credentials
	 * specified in wp-config.php. Requires `mysqlcheck` or `mariadb-check` client binary.
	 *
	 * [See docs](http://dev.mysql.com/doc/refman/5.7/en/repair-table.html) for
	 * more details on the `REPAIR TABLE` statement.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysqlcheck. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysqlcheck. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysqlcheck. [Refer to mysqlcheck docs](https://dev.mysql.com/doc/en/mysqlcheck.html).
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db repair
	 *     Success: Database repaired.
	 */
	public function repair( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			WP_CLI::warning( 'Database repair is not supported for SQLite databases.' );
			return;
		}

		$check_command = Utils\get_sql_check_command();
		if ( '' === $check_command ) {
			WP_CLI::error( 'The mysqlcheck or mariadb-check binary is not available.' );
		}

		// Escape the binary path too, as it may contain spaces (e.g. `C:\Program Files\...`).
		$command = Utils\esc_cmd( '%s' . $this->get_defaults_flag_string( $assoc_args ) . ' %s', $check_command, DB_NAME );
		WP_CLI::debug( "Running shell command: {$command}", 'db' );

		$assoc_args['repair'] = true;

		// Pass --silent to mysqlcheck when in quiet mode.
		if ( WP_CLI::get_config( 'quiet' ) ) {
			$assoc_args['silent'] = true;
		}

		self::run(
			$command,
			$assoc_args
		);

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );
		WP_CLI::success( 'Database repaired.' );
	}

	/**
	 * Opens a MySQL console using credentials from wp-config.php.
	 * Requires `mysql` or `mariadb` client binary to be available.
	 *
	 * ## OPTIONS
	 *
	 * [--database=<database>]
	 * : Use a specific database. Defaults to DB_NAME.
	 *
	 * [--default-character-set=<character-set>]
	 * : Use a specific character set. Defaults to DB_CHARSET when defined.
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysql. [Refer to mysql docs](https://dev.mysql.com/doc/en/mysql-command-options.html).
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     # Open MySQL console
	 *     $ wp db cli
	 *     mysql>
	 *
	 * @alias connect
	 */
	public function cli( $_, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			WP_CLI::warning( 'Interactive console (cli) is not supported for SQLite databases. Use `wp db query` instead.' );
			return;
		}

		if ( ! $this->is_mysql_binary_available() ) {
			WP_CLI::error( 'MySQL/MariaDB client binary is not available. Please install MySQL or MariaDB client tools.' );
		}

		$command = sprintf(
			'%s%s --no-auto-rehash',
			self::get_escaped_mysql_binary_path(),
			$this->get_defaults_flag_string( $assoc_args )
		);
		WP_CLI::debug( "Running shell command: {$command}", 'db' );

		if ( ! isset( $assoc_args['database'] ) ) {
			$assoc_args['database'] = DB_NAME;
		}

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );
		self::run( $command, $assoc_args, false, true );
	}

	/**
	 * Executes a SQL query against the database.
	 *
	 * Executes an arbitrary SQL query using `DB_HOST`, `DB_NAME`, `DB_USER`
	 * and `DB_PASSWORD` database credentials specified in wp-config.php.
	 * If MySQL/MariaDB client binaries are not available, falls back to
	 * executing queries via WordPress's `wpdb`.
	 *
	 * Use the `--skip-column-names` MySQL argument to exclude the headers
	 * from a SELECT query. Pipe the output to remove the ASCII table
	 * entirely.
	 *
	 * ## OPTIONS
	 *
	 * [<sql>]
	 * : A SQL query. If not passed, will try to read from STDIN.
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysql. [Refer to mysql docs](https://dev.mysql.com/doc/en/mysql-command-options.html).
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * [--skip-sql-mode-compat]
	 * : Run the query under the server's own SQL modes instead of adapting them to
	 * be WordPress-compatible. By default, the incompatible modes that WordPress
	 * disables in `wpdb` (such as `NO_ZERO_DATE` and `STRICT_TRANS_TABLES`) are
	 * stripped for the session, so statements against WordPress's zero-date schema
	 * behave the same as they do in WordPress itself.
	 *
	 * ## EXAMPLES
	 *
	 *     # Execute a query stored in a file
	 *     $ wp db query < debug.sql
	 *
	 *     # Query for a specific value in the database (pipe the result to remove the ASCII table borders)
	 *     $ wp db query 'SELECT option_value FROM wp_options WHERE option_name="home"' --skip-column-names
	 *     +---------------------+
	 *     | https://example.com |
	 *     +---------------------+
	 *
	 *     # Check all tables in the database
	 *     $ wp db query "CHECK TABLE $(wp db tables | paste -s -d, -);"
	 *     +---------------------------------------+-------+----------+----------+
	 *     | Table                                 | Op    | Msg_type | Msg_text |
	 *     +---------------------------------------+-------+----------+----------+
	 *     | wordpress_dbase.wp_users              | check | status   | OK       |
	 *     | wordpress_dbase.wp_usermeta           | check | status   | OK       |
	 *     | wordpress_dbase.wp_posts              | check | status   | OK       |
	 *     | wordpress_dbase.wp_comments           | check | status   | OK       |
	 *     | wordpress_dbase.wp_links              | check | status   | OK       |
	 *     | wordpress_dbase.wp_options            | check | status   | OK       |
	 *     | wordpress_dbase.wp_postmeta           | check | status   | OK       |
	 *     | wordpress_dbase.wp_terms              | check | status   | OK       |
	 *     | wordpress_dbase.wp_term_taxonomy      | check | status   | OK       |
	 *     | wordpress_dbase.wp_term_relationships | check | status   | OK       |
	 *     | wordpress_dbase.wp_termmeta           | check | status   | OK       |
	 *     | wordpress_dbase.wp_commentmeta        | check | status   | OK       |
	 *     +---------------------------------------+-------+----------+----------+
	 *
	 *     # Pass extra arguments through to MySQL
	 *     $ wp db query 'SELECT * FROM wp_options WHERE option_name="home"' --skip-column-names
	 *     +---+------+------------------------------+-----+
	 *     | 2 | home | http://wordpress-develop.dev | yes |
	 *     +---+------+------------------------------+-----+
	 *
	 * ## MULTISITE USAGE
	 *
	 * Please note that the global `--url` parameter will have no effect on this command.
	 * In order to query for data in a site other than your primary site,
	 * you will need to manually modify the table names to use the prefix that includes the site's ID.
	 *
	 * For example, to get the `home` option for your second site, modify the example above like so:
	 *
	 *     $ wp db query 'SELECT option_value FROM wp_2_options WHERE option_name="home"' --skip-column-names
	 *     +----------------------+
	 *     | https://example2.com |
	 *     +----------------------+
	 *
	 * To confirm the ID for the site you want to query, you can use the `wp site list` command:
	 *
	 *     # wp site list --fields=blog_id,url
	 *     +---------+-----------------------+
	 *     | blog_id | url                   |
	 *     +---------+-----------------------+
	 *     | 1       | https://example1.com/ |
	 *     | 2       | https://example2.com/ |
	 *     +---------+-----------------------+
	 */
	public function query( $args, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			// Get the query from args or STDIN.
			if ( ! empty( $args ) ) {
				$query = $args[0];
			} else {
				$query = stream_get_contents( STDIN );
			}

			if ( empty( $query ) ) {
				WP_CLI::error( 'No query specified.' );
			}

			$this->sqlite_query( $query, $assoc_args );
			return;
		}

		if ( ! $this->is_mysql_binary_available() ) {
			// Get the query from args or STDIN.
			if ( ! empty( $args ) ) {
				$query = $args[0];
			} else {
				$query = stream_get_contents( STDIN );
			}

			if ( empty( $query ) ) {
				WP_CLI::error( 'No query specified.' );
			}

			WP_CLI::debug( 'MySQL/MariaDB binary not available, falling back to wpdb.', 'db' );
			$this->wpdb_query( $query, $assoc_args );
			return;
		}

		$command = sprintf(
			'%s%s --no-auto-rehash',
			self::get_escaped_mysql_binary_path(),
			$this->get_defaults_flag_string( $assoc_args )
		);
		WP_CLI::debug( "Running shell command: {$command}", 'db' );

		$assoc_args['database'] = DB_NAME;

		// The query might come from STDIN.
		if ( ! empty( $args ) ) {
			$assoc_args['execute'] = $args[0];
		}

		// Adapt the session SQL mode to be WordPress-compatible via --init-command,
		// so it runs on connect before the query -- exactly like `wp db import` and
		// WordPress Core's own wpdb -- and composes with any caller-provided
		// --init-command. No separate probe connection is needed. Pass
		// --skip-sql-mode-compat to run under the server's own SQL modes instead.
		$this->apply_sql_mode_compat_init_command( $assoc_args, $assoc_args );
		unset( $assoc_args['skip-sql-mode-compat'] );

		$is_row_modifying_query = isset( $assoc_args['execute'] ) && preg_match( '/\b(UPDATE|DELETE|INSERT|REPLACE(?!\s*\()|LOAD DATA)\b/i', $assoc_args['execute'] );

		if ( $is_row_modifying_query ) {
			$assoc_args['execute'] .= '; SELECT ROW_COUNT();';
		}

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );

		if ( $is_row_modifying_query ) {
			list( $stdout, $stderr, $exit_code ) = self::run( $command, $assoc_args, false );
			$output_lines                        = explode( "\n", trim( $stdout ) );
			$affected_rows                       = (int) trim( end( $output_lines ) );
			if ( $exit_code ) {
				WP_CLI::error( "Query failed: {$stderr}" );
			}
			WP_CLI::success( "Query succeeded. Rows affected: {$affected_rows}" );
		} else {
			self::run( $command, $assoc_args );
		}
	}

	/**
	 * Exports the database to a file or to STDOUT.
	 *
	 * Runs `mysqldump` utility using `DB_HOST`, `DB_NAME`, `DB_USER` and
	 * `DB_PASSWORD` database credentials specified in wp-config.php. Accepts any valid [`mysqldump` flags](https://dev.mysql.com/doc/en/mysqldump.html#mysqldump-option-summary).
	 * Requires `mysqldump` or `mariadb-dump` client binary to be available.
	 *
	 * Passes `--set-gtid-purged=OFF` by default when the dump client supports it,
	 * so dumps from GTID-enabled servers can be imported back into the same server
	 * or without global privileges. Pass `--set-gtid-purged=AUTO` to keep GTID
	 * statements, e.g. when seeding a replica.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : The name of the SQL file to export. If '-', then outputs to STDOUT. If
	 * omitted, it will be '{dbname}-{Y-m-d}-{random-hash}.sql'.
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysqldump. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysqldump. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysqldump. [Refer to mysqldump docs](https://dev.mysql.com/doc/en/mysqldump.html#mysqldump-option-summary).
	 *
	 * [--tables=<tables>]
	 * : The comma separated list of specific tables to export. Excluding this parameter will export all tables in the database.
	 *
	 * [--exclude_tables=<tables>]
	 * : The comma separated list of specific tables that should be skipped from exporting. Excluding this parameter will export all tables in the database.
	 *
	 * [--exclude_tables_data=<tables>]
	 * : The comma separated list of specific tables for which only the structure will be exported. Excluding this parameter will export data for all tables in the export.
	 *   If the dump client does not support --ignore-table-data (MySQL's mysqldump), the structure of these tables is exported with a separate mysqldump run. Cannot be combined with --tables.
	 *
	 * [--include-tablespaces]
	 * : Skips adding the default --no-tablespaces option to mysqldump.
	 *
	 * [--porcelain]
	 * : Output filename for the exported database.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     # Export database with `--skip-opt` and `--add-drop-table` mysqldump flags
	 *     $ wp db export --skip-opt --add-drop-table
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export certain tables
	 *     $ wp db export --tables=wp_options,wp_users
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export all tables matching a wildcard
	 *     $ wp db export --tables=$(wp db tables 'wp_user*' --format=csv)
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export all tables matching prefix
	 *     $ wp db export --tables=$(wp db tables --all-tables-with-prefix --format=csv)
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export certain posts without create table statements
	 *     $ wp db export --no-create-info=true --tables=wp_posts --where="ID in (100,101,102)"
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export relating meta for certain posts without create table statements
	 *     $ wp db export --no-create-info=true --tables=wp_postmeta --where="post_id in (100,101,102)"
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Skip certain tables from the exported database
	 *     $ wp db export --exclude_tables=wp_options,wp_users
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Skip all tables matching a wildcard from the exported database
	 *     $ wp db export --exclude_tables=$(wp db tables 'wp_user*' --format=csv)
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Skip all tables matching prefix from the exported database
	 *     $ wp db export --exclude_tables=$(wp db tables --all-tables-with-prefix --format=csv)
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Skip data of certain tables from the exported database
	 *     $ wp db export --exclude_tables_data=wp_actionscheduler_logs
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export database and keep GTID statements (e.g. to seed a replica)
	 *     $ wp db export --set-gtid-purged=AUTO
	 *     Success: Exported to 'wordpress_dbase-db72bb5.sql'.
	 *
	 *     # Export database to STDOUT.
	 *     $ wp db export -
	 *     -- MySQL dump 10.13  Distrib 5.7.19, for osx10.12 (x86_64)
	 *     --
	 *     -- Host: localhost    Database: wpdev
	 *     -- ------------------------------------------------------
	 *     -- Server version    5.7.19
	 *     ...
	 *
	 * @alias dump
	 */
	public function export( $args, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		if ( ! empty( $args[0] ) ) {
			$result_file = $args[0];
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- WordPress is not loaded.
			$hash        = substr( md5( (string) mt_rand() ), 0, 7 );
			$result_file = sprintf( '%s-%s-%s.sql', DB_NAME, date( 'Y-m-d' ), $hash ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date

		}

		if ( $this->is_sqlite() ) {
			$this->sqlite_export( $result_file, $assoc_args );
			return;
		}

		$stdout    = ( '-' === $result_file );
		$porcelain = Utils\get_flag_value( $assoc_args, 'porcelain' );

		// Bail if both porcelain and STDOUT are set.
		if ( $stdout && $porcelain ) {
			WP_CLI::error( 'Porcelain is not allowed when output mode is STDOUT.' );
		}

		if ( ! $stdout ) {
			$assoc_args['result-file'] = $result_file;
		}

		$dump_command = Utils\get_sql_dump_command();
		if ( '' === $dump_command ) {
			WP_CLI::error( 'The mysqldump or mariadb-dump binary is not available.' );
		}

		$mysqldump_binary = $dump_command;

		$support_column_statistics = $this->command_supports_option( $mysqldump_binary, 'column-statistics' );

		/*
		 * In case that `--default-character-set` is not given and `DB_CHARSET` is `utf8`,
		 * we try to deduce what the actual character set for the posts table of the
		 * current database is and use `utf8mb4` as a `default-character-set` if that
		 * seems like the safer default, to ensure emojis are encoded correctly.
		 */
		if (
			! isset( $assoc_args['default-character-set'] )
			&&
			( defined( 'DB_CHARSET' ) && self::ENCODING_UTF8 === constant( 'DB_CHARSET' ) )
			&&
			self::ENCODING_UTF8MB4 === $this->get_posts_table_charset( $assoc_args )
		) {
			WP_CLI::debug( 'Setting missing default character set to ' . self::ENCODING_UTF8MB4, 'db' );
			$assoc_args['default-character-set'] = self::ENCODING_UTF8MB4;
		}

		$defaults_flag = $this->get_defaults_flag_string( $assoc_args );
		// The binary path may contain spaces (e.g. `C:\Program Files\...`), so it is escaped:
		// it goes through esc_cmd() as an argument below, so a `%` in it is not taken as a placeholder.
		WP_CLI::debug( 'Running initial shell command: ' . escapeshellarg( $mysqldump_binary ) . $defaults_flag, 'db' );
		$initial_command = '%s' . $defaults_flag . ' ';

		$default_arguments = [ '%s' ];

		if ( $support_column_statistics ) {
			$default_arguments[] = '--skip-column-statistics';
		}

		if ( ! Utils\get_flag_value( $assoc_args, 'include-tablespaces', false ) ) {
			$default_arguments[] = '--no-tablespaces';
		}

		/*
		 * On servers with GTIDs enabled, mysqldump writes
		 * SET @@GLOBAL.GTID_PURGED statements into the dump by default.
		 * Importing such a dump back into the same server fails with
		 * ERROR 3546 (the GTID set overlaps @@GLOBAL.GTID_EXECUTED), and
		 * importing as a user without SUPER/SYSTEM_VARIABLES_ADMIN fails
		 * with ERROR 1227, so the dump cannot be restored at all. A
		 * WordPress site export does not need to restore GTIDs, so turn
		 * them off by default, as mysqldump's own warning suggests.
		 * Users who need GTIDs can pass --set-gtid-purged explicitly.
		 * Only add the flag when the dump client supports it, as
		 * MariaDB's client may not.
		 */
		if ( ! isset( $assoc_args['set-gtid-purged'] )
			&& $this->command_supports_option( $mysqldump_binary, 'set-gtid-purged' ) ) {
			$default_arguments[] = '--set-gtid-purged=OFF';
		}

		$command = $initial_command . implode( ' ', $default_arguments );

		$command_esc_args = [ $mysqldump_binary, DB_NAME ];

		$has_tables = isset( $assoc_args['tables'] );

		if ( isset( $assoc_args['tables'] ) ) {
			$tables = explode( ',', trim( $assoc_args['tables'], ',' ) );
			unset( $assoc_args['tables'] );
			$command .= ' --tables';
			foreach ( $tables as $table ) {
				$command           .= ' %s';
				$command_esc_args[] = trim( $table );
			}
		}

		$ignored_tables = [];

		$exclude_tables = Utils\get_flag_value( $assoc_args, 'exclude_tables' );
		if ( isset( $exclude_tables ) ) {
			$tables = explode( ',', trim( $assoc_args['exclude_tables'], ',' ) );
			unset( $assoc_args['exclude_tables'] );
			foreach ( $tables as $table ) {
				$ignored_tables[]   = trim( $table );
				$command           .= ' --ignore-table';
				$command           .= ' %s';
				$command_esc_args[] = trim( DB_NAME . '.' . $table );
			}
		}

		$exclude_tables_data = Utils\get_flag_value( $assoc_args, 'exclude_tables_data', '' );
		$structure_only_dump = '';
		unset( $assoc_args['exclude_tables_data'] );
		if ( is_string( $exclude_tables_data ) && '' !== trim( $exclude_tables_data, ', ' ) ) {
			// The dump client ignores --ignore-table-data for tables named with --tables.
			if ( $has_tables ) {
				WP_CLI::error( 'The --exclude_tables_data option cannot be combined with --tables.' );
			}

			$tables = array_values( array_diff( array_map( 'trim', explode( ',', $exclude_tables_data ) ), [ '' ] ) );

			// WP-CLI parses --no-data as `data => false`, but --no-data=true is kept as it is.
			$is_negated = static function ( $flag ) use ( $assoc_args ) {
				return ( array_key_exists( $flag, $assoc_args ) && false === $assoc_args[ $flag ] )
					|| filter_var( Utils\get_flag_value( $assoc_args, "no-{$flag}", false ), FILTER_VALIDATE_BOOLEAN );
			};

			// --ignore-table-data is a dump client option, so check the client rather than the server.
			if ( $this->command_supports_option( $mysqldump_binary, 'ignore-table-data' ) ) {
				foreach ( $tables as $table ) {
					$command           .= ' --ignore-table-data';
					$command           .= ' %s';
					$command_esc_args[] = DB_NAME . '.' . $table;
				}
			} elseif ( ! $is_negated( 'data' ) ) {
				// MySQL's mysqldump has no --ignore-table-data. Skip the tables in the main dump,
				// and add their structure from a separate dump.
				$tables      = array_values( array_diff( $tables, $ignored_tables ) );
				$views       = [];
				$table_types = $this->get_table_types( $assoc_args, $defaults_flag );

				if ( null !== $table_types ) {
					// Like --ignore-table-data, skip tables that do not exist. Views have no data.
					$tables = array_values(
						array_filter(
							$tables,
							static function ( $table ) use ( $table_types ) {
								$table_types = array_change_key_case( $table_types );
								return isset( $table_types[ strtolower( $table ) ] ) && 'VIEW' !== $table_types[ strtolower( $table ) ];
							}
						)
					);

					// A view can only be created after the tables it uses, so export all views with the separate dump.
					$views = array_values( array_diff( array_map( 'strval', array_keys( $table_types, 'VIEW', true ) ), $ignored_tables ) );
				}

				// Without table definitions in the export there is no structure to add.
				if ( ! empty( $tables ) && ! $is_negated( 'create-info' ) ) {
					if ( Utils\get_flag_value( $assoc_args, 'xml' ) ) {
						WP_CLI::error( sprintf( 'The --exclude_tables_data option cannot be combined with --xml, because "%s" does not support --ignore-table-data.', $mysqldump_binary ) );
					}

					$tables              = array_merge( $tables, $views );
					$structure_only_dump = $this->get_structure_dump( $mysqldump_binary, $defaults_flag, $default_arguments, $tables, $assoc_args );
				}

				foreach ( $tables as $table ) {
					$command           .= ' --ignore-table';
					$command           .= ' %s';
					$command_esc_args[] = DB_NAME . '.' . $table;
				}
			}
		}

		$escaped_command = Utils\esc_cmd( $command, ...$command_esc_args );

		// Remove parameters not needed for SQL run.
		unset( $assoc_args['porcelain'] );

		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );
		self::run( $escaped_command, $assoc_args );

		if ( '' !== $structure_only_dump ) {
			if ( $stdout ) {
				fwrite( STDOUT, $structure_only_dump );
			} elseif ( false === file_put_contents( $result_file, $structure_only_dump, FILE_APPEND ) ) {
				WP_CLI::error( sprintf( "Could not add the table structures to '%s'.", $result_file ) );
			}
		}

		if ( $porcelain ) {
			WP_CLI::line( $result_file );
		} elseif ( ! $stdout ) {
			WP_CLI::success( sprintf( "Exported to '%s'.", $result_file ) );
		}
	}

	/**
	 * Dump the structure of tables and views without their data.
	 *
	 * @param string   $mysqldump_binary  Path to the dump client.
	 * @param string   $defaults_flag     Flag that controls the use of MySQL option files.
	 * @param string[] $default_arguments Arguments of the main dump, the first one is the placeholder for the database.
	 * @param string[] $tables            Names of the tables and views.
	 * @param array    $assoc_args        Associative arguments of the main dump.
	 * @return string SQL dump.
	 */
	private function get_structure_dump( $mysqldump_binary, $defaults_flag, $default_arguments, $tables, $assoc_args ) {
		// The main dump already covers what does not belong to a single table.
		$assoc_args = array_diff_key(
			$assoc_args,
			array_flip(
				[
					'result-file',
					'porcelain',
					'routines',
					'events',
					'databases',
					'all-databases',
					'source-data',
					'master-data',
					'dump-replica',
					'dump-slave',
					'delete-source-logs',
					'delete-master-logs',
					'flush-logs',
				]
			)
		);

		// Set the GTIDs only once. COMMENTED still keeps the statements out of the binary log.
		if ( isset( $assoc_args['set-gtid-purged'] ) && 'OFF' !== strtoupper( (string) $assoc_args['set-gtid-purged'] ) ) {
			$assoc_args['set-gtid-purged'] = $this->command_supports_option( $mysqldump_binary, 'COMMENTED' ) ? 'COMMENTED' : 'OFF';
		}

		$command = '%s' . $defaults_flag . ' ' . implode( ' ', $default_arguments ) . ' --no-data --tables' . str_repeat( ' %s', count( $tables ) );

		list( $stdout, $stderr, $exit_code ) = self::run(
			Utils\esc_cmd( $command, $mysqldump_binary, DB_NAME, ...$tables ),
			$assoc_args,
			false
		);

		if ( $exit_code ) {
			WP_CLI::error( sprintf( 'Could not export the structure of the tables listed in --exclude_tables_data: %s', trim( $stderr ) ) );
		}

		return $stdout;
	}

	/**
	 * Get the types of all tables and views in the database.
	 *
	 * @param array  $assoc_args    Associative arguments of the export, for the connection options.
	 * @param string $defaults_flag Flag that controls the use of MySQL option files.
	 * @return array<string>|null Types (such as 'BASE TABLE' or 'VIEW') by table name, or null if they could not be queried.
	 */
	private function get_table_types( $assoc_args, $defaults_flag ) {
		// Connect in the same way as the dump client.
		$query_args = array_filter(
			$assoc_args,
			static function ( $option ) {
				return 1 === preg_match( '/^(dbuser|dbpass|user|password|host|port|socket|protocol|login-path|default-auth|plugin-dir|enable-cleartext-plugin|(skip-)?(ssl|tls|get-server-public-key|server-public-key)(-.+)?)$/', (string) $option );
			},
			ARRAY_FILTER_USE_KEY
		);

		$query_args['execute'] = "SELECT table_name, table_type FROM information_schema.`TABLES` WHERE table_schema = '" . DB_NAME . "';";

		list( $stdout, $stderr, $exit_code ) = self::run(
			self::get_escaped_mysql_binary_path() . $defaults_flag . ' --no-auto-rehash --batch --skip-column-names',
			$query_args,
			false
		);

		if ( $exit_code ) {
			WP_CLI::debug( "Could not list the tables: {$stderr}", 'db' );
			return null;
		}

		$types = [];
		foreach ( explode( "\n", trim( $stdout ) ) as $line ) {
			$columns = explode( "\t", trim( $line ) );
			if ( 2 === count( $columns ) ) {
				$types[ $columns[0] ] = $columns[1];
			}
		}

		return $types;
	}

	/**
	 * Get the current character set of the posts table.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return string Posts table character set.
	 */
	private function get_posts_table_charset( $assoc_args ) {
		$query = 'SELECT CCSA.character_set_name '
				. 'FROM information_schema.`TABLES` T, '
				. 'information_schema.`COLLATION_CHARACTER_SET_APPLICABILITY` CCSA '
				. 'WHERE CCSA.collation_name = T.table_collation '
				. "AND T.table_schema = '" . DB_NAME . "' "
				. "AND T.table_name LIKE '%\_posts';";

		list( $stdout, $stderr, $exit_code ) = self::run(
			sprintf(
				'%s%s --no-auto-rehash --batch --skip-column-names',
				self::get_escaped_mysql_binary_path(),
				$this->get_defaults_flag_string( $assoc_args )
			),
			[ 'execute' => $query ],
			false
		);

		if ( $exit_code ) {
			WP_CLI::warning(
				'Failed to get current character set of the posts table.'
				. ( ! empty( $stderr ) ? " Reason: {$stderr}" : '' )
			);

			return self::ENCODING_UTF8MB4;
		}

		$stdout = trim( $stdout );

		WP_CLI::debug( "Detected character set of the posts table: {$stdout}.", 'db' );

		return $stdout;
	}

	/**
	 * Check whether a shell command advertises support for a specific option in `--help`.
	 *
	 * @param string $command Path to the binary to inspect (unescaped).
	 * @param string $option  Option name to look for.
	 * @return bool Whether the option is listed in help output.
	 */
	private function command_supports_option( $command, $option ) {
		static $help_output = [];

		if ( ! isset( $help_output[ $command ] ) ) {
			$result                  = Process::create( escapeshellarg( $command ) . ' --help' )->run();
			$help_output[ $command ] = $result->stdout . $result->stderr;
		}

		return false !== strpos( $help_output[ $command ], $option );
	}

	/**
	 * Imports a database from a file or from STDIN.
	 *
	 * Runs SQL queries using `DB_HOST`, `DB_NAME`, `DB_USER` and
	 * `DB_PASSWORD` database credentials specified in wp-config.php. This
	 * does not create database by itself and only performs whatever tasks are
	 * defined in the SQL. If MySQL/MariaDB client binaries are not available,
	 * falls back to importing via WordPress's `wpdb`. The fallback reads the
	 * whole file into memory, so it is slower and needs more memory than the
	 * client binaries for large imports.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : The name of the SQL file to import. If '-', then reads from STDIN. If omitted, it will look for '{dbname}.sql'.
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql. Defaults to DB_PASSWORD.
	 *
	 * [--<field>=<value>]
	 * : Extra arguments to pass to mysql. [Refer to mysql binary docs](https://dev.mysql.com/doc/refman/8.0/en/mysql-command-options.html).
	 *
	 * [--skip-optimization]
	 * : Do not disable unique checks and foreign key checks during import.
	 *
	 * [--skip-sql-mode-compat]
	 * : Do not adapt the session SQL mode for WordPress compatibility. By default, `wp db import` strips the SQL modes that WordPress Core disables (such as `STRICT_TRANS_TABLES` and `NO_ZERO_DATE`) so that dumps containing legacy values like `0000-00-00` import cleanly. Pass this flag to import under the server's own SQL modes instead.
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     # Import MySQL from a file.
	 *     $ wp db import wordpress_dbase.sql
	 *     Success: Imported from 'wordpress_dbase.sql'.
	 */
	public function import( $args, $assoc_args ) {
		$this->maybe_load_sqlite_dropin();

		$is_stdin = false;
		if ( ! empty( $args[0] ) ) {
			$result_file = $args[0];
			$is_stdin    = '-' === $result_file;
		} else {
			$result_file = sprintf( '%s.sql', DB_NAME );
		}

		if ( $this->is_sqlite() ) {
			$this->sqlite_import( $result_file, $assoc_args );
			return;
		}

		if ( ! $this->is_mysql_binary_available() ) {
			if ( '-' === $result_file ) {
				$sql_content = stream_get_contents( STDIN );
				if ( false === $sql_content ) {
					WP_CLI::error( 'Failed to read from STDIN.' );
				}
				$result_file = 'STDIN';
			} else {
				if ( ! is_readable( $result_file ) ) {
					WP_CLI::error( sprintf( 'Import file missing or not readable: %s', $result_file ) );
				}
				$sql_content = file_get_contents( $result_file );
				if ( false === $sql_content ) {
					WP_CLI::error( sprintf( 'Could not read import file: %s', $result_file ) );
				}
			}

			WP_CLI::debug( 'MySQL/MariaDB binary not available, falling back to wpdb for import.', 'db' );
			$this->wpdb_import( $sql_content, $assoc_args );
			WP_CLI::success( sprintf( "Imported from '%s'.", $result_file ) );
			return;
		}

		// Process options to MySQL.
		$mysql_args = array_merge(
			[
				'database'    => DB_NAME,
				'binary-mode' => true,
			],
			self::get_dbuser_dbpass_args( $assoc_args ),
			self::get_mysql_args( $assoc_args )
		);

		// Adapt the session SQL mode to be WordPress-compatible via --init-command,
		// so it runs on connect before any SQL is read. This covers both file and
		// STDIN imports, composes with any caller-provided --init-command, and needs
		// no separate probe connection.
		$this->apply_sql_mode_compat_init_command( $mysql_args, $assoc_args );

		if ( ! $is_stdin ) {
			if ( ! is_readable( $result_file ) ) {
				WP_CLI::error( sprintf( 'Import file missing or not readable: %s', $result_file ) );
			}
		} else {
			$result_file = 'STDIN';
		}

		if ( ! Utils\get_flag_value( $assoc_args, 'skip-optimization' ) ) {
			$optimization_sql = 'SET unique_checks = 0; SET foreign_key_checks = 0;';
			if ( isset( $mysql_args['init-command'] ) && '' !== trim( $mysql_args['init-command'] ) ) {
				$mysql_args['init-command'] .= '; ' . $optimization_sql;
			} else {
				$mysql_args['init-command'] = $optimization_sql;
			}
		}

		$command = sprintf(
			'%s%s --no-auto-rehash',
			self::get_escaped_mysql_binary_path(),
			$this->get_defaults_flag_string( $assoc_args )
		);

		if ( ! $is_stdin ) {
			$command .= ' < ' . escapeshellarg( $result_file );
		}

		WP_CLI::debug( "Running shell command: {$command}", 'db' );
		WP_CLI::debug( 'Associative arguments: ' . json_encode( $assoc_args ), 'db' );

		self::run( $command, $mysql_args );

		WP_CLI::success( sprintf( "Imported from '%s'.", $result_file ) );
	}

	/**
	 * Lists the database tables.
	 *
	 * Defaults to all tables registered to the $wpdb database handler.
	 *
	 * ## OPTIONS
	 *
	 * [<table>...]
	 * : List tables based on wildcard search, e.g. 'wp_*_options' or 'wp_post?'.
	 *
	 * [--scope=<scope>]
	 * : List tables based on the scope.
	 *
	 * - all: returns 'all' and 'global' tables. No old tables are returned.
	 * - blog: returns the blog-level tables for the queried blog.
	 * - global: returns the global tables for the installation, returning multisite tables only on multisite.
	 * - ms_global: returns the multisite global tables, regardless if current installation is multisite.
	 * - old: returns tables which are deprecated.
	 * ---
	 * default: all
	 * options:
	 *   - all
	 *   - blog
	 *   - global
	 *   - ms_global
	 *   - old
	 * ---
	 *
	 * [--network]
	 * : List all the tables in a multisite install.
	 *
	 * [--all-tables-with-prefix]
	 * : List all tables that match the table prefix even if not registered on $wpdb. Overrides --network.
	 *
	 * [--all-tables]
	 * : List all tables in the database, regardless of the prefix, and even if not registered on $wpdb. Overrides --all-tables-with-prefix.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: list
	 * options:
	 *   - list
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # List tables for a single site, without shared tables like 'wp_users'
	 *     $ wp db tables --scope=blog --url=sub.example.com
	 *     wp_3_posts
	 *     wp_3_comments
	 *     wp_3_options
	 *     wp_3_postmeta
	 *     wp_3_terms
	 *     wp_3_term_taxonomy
	 *     wp_3_term_relationships
	 *     wp_3_termmeta
	 *     wp_3_commentmeta
	 *
	 *     # Export only tables for a single site
	 *     $ wp db export --tables=$(wp db tables --url=sub.example.com --format=csv)
	 *     Success: Exported to wordpress_dbase.sql
	 *
	 * @when after_wp_load
	 *
	 * @param array<string> $args Positional arguments.
	 * @param array{scope?: string, network?: bool, 'all-tables-with-prefix'?: bool, 'all-tables'?: bool, format: string} $assoc_args Associative arguments.
	 */
	public function tables( $args, $assoc_args ) {

		$format = Utils\get_flag_value( $assoc_args, 'format' );
		unset( $assoc_args['format'] );

		if ( empty( $args ) && empty( $assoc_args ) ) {
			$assoc_args['scope'] = 'all';
		}

		$tables = Utils\wp_get_table_names( $args, $assoc_args );

		if ( 'csv' === $format ) {
			WP_CLI::line( implode( ',', $tables ) );
		} else {
			foreach ( $tables as $table ) {
				WP_CLI::line( $table );
			}
		}
	}

	/**
	 * Displays the database name and size.
	 *
	 * Display the database name and size for `DB_NAME` specified in wp-config.php.
	 * The size defaults to a human-readable number.
	 *
	 * The reported size is the sum of the data and the index size. Both can be
	 * displayed separately by adding them to `--fields`. For SQLite, the database
	 * size is the size of the database file, which also includes overhead such as
	 * free pages.
	 *
	 * Available size formats include:
	 * * b (bytes)
	 * * kb (kilobytes)
	 * * mb (megabytes)
	 * * gb (gigabytes)
	 * * tb (terabytes)
	 * * B   (ISO Byte setting, with no conversion)
	 * * KB  (ISO Kilobyte setting, with 1 KB  = 1,000 B)
	 * * KiB (ISO Kibibyte setting, with 1 KiB = 1,024 B)
	 * * MB  (ISO Megabyte setting, with 1 MB  = 1,000 KB)
	 * * MiB (ISO Mebibyte setting, with 1 MiB = 1,024 KiB)
	 * * GB  (ISO Gigabyte setting, with 1 GB  = 1,000 MB)
	 * * GiB (ISO Gibibyte setting, with 1 GiB = 1,024 MiB)
	 * * TB  (ISO Terabyte setting, with 1 TB  = 1,000 GB)
	 * * TiB (ISO Tebibyte setting, with 1 TiB = 1,024 GiB)
	 *
	 * ## OPTIONS
	 *
	 * [--size_format=<format>]
	 * : Display the database size only, as a bare number.
	 * ---
	 * options:
	 *   - b
	 *   - kb
	 *   - mb
	 *   - gb
	 *   - tb
	 *   - B
	 *   - KB
	 *   - KiB
	 *   - MB
	 *   - MiB
	 *   - GB
	 *   - GiB
	 *   - TB
	 *   - TiB
	 * ---
	 *
	 * [--tables]
	 * : Display each table name and size instead of the database size.
	 *
	 * [--human-readable]
	 * : Display database sizes in human readable formats.
	 *
	 * [--fields=<fields>]
	 * : Get a specific subset of the fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * [--scope=<scope>]
	 * : Can be all, global, ms_global, blog, or old tables. Defaults to all.
	 *
	 * [--network]
	 * : List all the tables in a multisite install.
	 *
	 * [--decimals=<decimals>]
	 * : Number of digits after decimal point. Defaults to 0, or 2 when using --human-readable.
	 *
	 * [--all-tables-with-prefix]
	 * : List all tables that match the table prefix even if not registered on $wpdb. Overrides --network.
	 *
	 * [--all-tables]
	 * : List all tables in the database, regardless of the prefix, and even if not registered on $wpdb. Overrides --all-tables-with-prefix.
	 *
	 * [--order=<order>]
	 * : Ascending or Descending order.
	 * ---
	 * default: asc
	 * options:
	 *   - asc
	 *   - desc
	 * ---
	 *
	 * [--orderby=<orderby>]
	 * : Order by fields.
	 * ---
	 * default: name
	 * options:
	 *   - name
	 *   - size
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default:
	 *
	 * * Name
	 * * Size
	 *
	 * These fields are optionally available:
	 *
	 * * Data
	 * * Index
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db size
	 *     +-------------------+------+
	 *     | Name              | Size |
	 *     +-------------------+------+
	 *     | wordpress_default | 6 MB |
	 *     +-------------------+------+
	 *
	 *     $ wp db size --tables
	 *     +-----------------------+-------+
	 *     | Name                  | Size  |
	 *     +-----------------------+-------+
	 *     | wp_users              | 64 KB |
	 *     | wp_usermeta           | 48 KB |
	 *     | wp_posts              | 80 KB |
	 *     | wp_comments           | 96 KB |
	 *     | wp_links              | 32 KB |
	 *     | wp_options            | 32 KB |
	 *     | wp_postmeta           | 48 KB |
	 *     | wp_terms              | 48 KB |
	 *     | wp_term_taxonomy      | 48 KB |
	 *     | wp_term_relationships | 32 KB |
	 *     | wp_termmeta           | 48 KB |
	 *     | wp_commentmeta        | 48 KB |
	 *     +-----------------------+-------+
	 *
	 *     $ wp db size --fields=Name,Data,Index,Size --human-readable
	 *     +-------------------+---------+--------+---------+
	 *     | Name              |    Data |  Index |    Size |
	 *     +-------------------+---------+--------+---------+
	 *     | wordpress_default | 3.43 GB | 2.8 GB | 6.23 GB |
	 *     +-------------------+---------+--------+---------+
	 *
	 *     $ wp db size --size_format=b
	 *     5865472
	 *
	 *     $ wp db size --size_format=kb
	 *     5728
	 *
	 *     $ wp db size --size_format=mb
	 *     6
	 *
	 * @when after_wp_load
	 *
	 * @param array $args Positional arguments. Unused.
	 * @param array{size_format?: string, tables?: bool, 'human-readable'?: bool, fields?: string, format?: string, scope?: string, network?: bool, decimals?: string, 'all-tables-with-prefix'?: bool, 'all-tables'?: bool, order: string, orderby: string} $assoc_args Associative arguments.
	 */
	public function size( $args, $assoc_args ) {
		global $wpdb;

		$format                 = Utils\get_flag_value( $assoc_args, 'format' );
		$size_format            = Utils\get_flag_value( $assoc_args, 'size_format' );
		$human_readable         = Utils\get_flag_value( $assoc_args, 'human-readable', false );
		$tables                 = Utils\get_flag_value( $assoc_args, 'tables' );
		$tables                 = ! empty( $tables );
		$all_tables             = Utils\get_flag_value( $assoc_args, 'all-tables' );
		$all_tables_with_prefix = Utils\get_flag_value( $assoc_args, 'all-tables-with-prefix' );
		$order                  = Utils\get_flag_value( $assoc_args, 'order', 'asc' );
		$orderby                = Utils\get_flag_value( $assoc_args, 'orderby', null );
		$fields                 = Utils\get_flag_value( $assoc_args, 'fields', '' );

		if ( ! is_null( $size_format ) && $human_readable ) {
			WP_CLI::error( 'Cannot use --size_format and --human-readable arguments at the same time.' );
		}

		$custom_fields = '' !== $fields;
		$fields        = $custom_fields ? array_map( 'trim', explode( ',', (string) $fields ) ) : [ 'Name', 'Size' ];
		$show_details  = (bool) array_intersect( [ 'Data', 'Index' ], $fields );

		unset( $assoc_args['format'] );
		unset( $assoc_args['size_format'] );
		unset( $assoc_args['human-readable'] );
		unset( $assoc_args['tables'] );
		unset( $assoc_args['fields'] );

		if ( empty( $args ) && empty( $assoc_args ) ) {
			$assoc_args['scope'] = 'all';
		}

		// Build rows for the formatter.
		$rows = [];

		$is_sqlite = $this->is_sqlite();

		if ( ! $is_sqlite ) {
			// MySQL 8.0+ caches table statistics in information_schema.TABLES for 24 hours by default.
			// Bypass the cache for this session so reported sizes reflect recent changes.
			if ( $wpdb->get_var( "SHOW VARIABLES LIKE 'information_schema_stats_expiry'" ) ) {
				$suppress = $wpdb->suppress_errors( true );
				$wpdb->query( 'SET SESSION information_schema_stats_expiry = 0' );
				$wpdb->suppress_errors( $suppress );
			}
		}

		if ( $tables || $all_tables || $all_tables_with_prefix ) {

			// Add all of the table sizes.
			foreach ( Utils\wp_get_table_names( $args, $assoc_args ) as $table_name ) {

				// Get the table size.
				if ( $is_sqlite ) {
					$sqlite_sizes = $this->sqlite_size_breakdown( $table_name );

					$data_bytes  = $sqlite_sizes['data'];
					$index_bytes = $sqlite_sizes['index'];
				} else {
					$table_sizes = $wpdb->get_row(
						$wpdb->prepare(
							'SELECT SUM(data_length) AS data_length, SUM(index_length) AS index_length FROM information_schema.TABLES where table_schema = %s and Table_Name = %s GROUP BY Table_Name LIMIT 1',
							DB_NAME,
							$table_name
						),
						ARRAY_A
					);

					$data_bytes  = self::get_size_value( $table_sizes, 'data_length' );
					$index_bytes = self::get_size_value( $table_sizes, 'index_length' );
				}

				// Add the table size to the list.
				$rows[] = [
					'Name'  => $table_name,
					'Data'  => $data_bytes,
					'Index' => $index_bytes,
					'Size'  => $data_bytes + $index_bytes,
					'Bytes' => $data_bytes + $index_bytes,
				];
			}
		} else {

			// Get the database size.
			if ( $is_sqlite ) {
				$db_bytes = $this->sqlite_size();
				$db_path  = $this->get_sqlite_db_path();
				$db_name  = $db_path ? basename( $db_path ) : '';

				// Unlike the file size, these do not cover overhead such as free pages.
				$sqlite_sizes = $show_details ? $this->sqlite_size_breakdown() : [
					'data'  => 0,
					'index' => 0,
				];

				$data_bytes  = $sqlite_sizes['data'];
				$index_bytes = $sqlite_sizes['index'];
			} else {
				$db_sizes = $wpdb->get_row(
					$wpdb->prepare(
						'SELECT SUM(data_length) AS data_length, SUM(index_length) AS index_length FROM information_schema.TABLES where table_schema = %s GROUP BY table_schema;',
						DB_NAME
					),
					ARRAY_A
				);

				$data_bytes  = self::get_size_value( $db_sizes, 'data_length' );
				$index_bytes = self::get_size_value( $db_sizes, 'index_length' );
				$db_bytes    = $data_bytes + $index_bytes;
				$db_name     = DB_NAME;
			}

			// Add the database size to the list.
			$rows[] = [
				'Name'  => $db_name,
				'Data'  => $data_bytes,
				'Index' => $index_bytes,
				'Size'  => $db_bytes,
				'Bytes' => $db_bytes,
			];
		}

		// Human readable sizes are of little use without any precision.
		$decimals = (int) Utils\get_flag_value( $assoc_args, 'decimals', $human_readable ? 2 : 0 );

		if ( ! empty( $size_format ) && ! $tables && ! $format && ! $human_readable && ! $custom_fields && true !== $all_tables && true !== $all_tables_with_prefix ) {
			// Display the database size as a bare number.
			WP_CLI::line( (string) round( (int) $rows[0]['Bytes'] / self::get_size_divisor( $size_format ), $decimals ) );
			return;
		}

		foreach ( $rows as $index => $row ) {
			foreach ( [ 'Data', 'Index', 'Size' ] as $field ) {
				$bytes = (int) $row[ $field ];

				if ( empty( $size_format ) && ! $human_readable ) {
					$rows[ $index ][ $field ] = $bytes . ' B';
					continue;
				}

				$field_size_format = $human_readable ? self::get_human_readable_size_format( $bytes, $decimals ) : $size_format;
				$size_format_label = preg_replace( '/IB$/u', 'iB', strtoupper( $field_size_format ) );

				$rows[ $index ][ $field ] = round( $bytes / self::get_size_divisor( $field_size_format ), $decimals ) . ' ' . $size_format_label;
			}
		}

		// Sort the rows by user input
		if ( $orderby ) {
			usort(
				$rows,
				function ( $a, $b ) use ( $order, $orderby ) {

					$orderby_array          = 'asc' === $order ? array( $a, $b ) : array( $b, $a );
					list( $first, $second ) = $orderby_array;

					if ( 'size' === $orderby ) {
						return $first['Bytes'] <=> $second['Bytes'];
					}

					return strcmp( $first['Name'], $second['Name'] );
				}
			);
		}

		// Display the rows.
		$args = [
			'format'     => $format,
			'fields'     => $fields,
			'alignments' => array_fill_keys( array_intersect( [ 'Data', 'Index', 'Size' ], $fields ), Column::ALIGN_RIGHT ),
		];

		$formatter = new Formatter( $args, $fields );
		$formatter->display_items( $rows );
	}

	/**
	 * Returns the size of a column of a database size query result.
	 *
	 * @param mixed  $result Result of a database size query.
	 * @param string $column Name of the column holding the size.
	 * @return int Number of bytes.
	 */
	private static function get_size_value( $result, $column ) {
		if ( ! is_array( $result ) || ! isset( $result[ $column ] ) || ! is_numeric( $result[ $column ] ) ) {
			return 0;
		}

		return (int) $result[ $column ];
	}

	/**
	 * Returns the size format that fits the given number of bytes best.
	 *
	 * @param int $bytes    Number of bytes.
	 * @param int $decimals Number of digits after the decimal point.
	 * @return string Size format, for example `KB`.
	 */
	private static function get_human_readable_size_format( $bytes, $decimals ) {
		$sizes = [ 'B', 'KB', 'MB', 'GB', 'TB' ];

		$size_key = $bytes > 0 ? (int) floor( log( $bytes ) / log( 1000 ) ) : 0;
		$size_key = min( $size_key, count( $sizes ) - 1 );

		// Rounding can tip the value into the next size format, for example 999.95 KB.
		if ( $size_key < count( $sizes ) - 1 && round( $bytes / pow( 1000, $size_key ), $decimals ) >= 1000 ) {
			++$size_key;
		}

		return $sizes[ $size_key ];
	}

	/**
	 * Returns the number of bytes a given size format holds.
	 *
	 * @param string $size_format Size format, for example `mb` or `KiB`.
	 * @return int Number of bytes.
	 */
	private static function get_size_divisor( $size_format ) {
		switch ( $size_format ) {
			case 'TB':
				return (int) pow( 1000, 4 );

			case 'GB':
				return (int) pow( 1000, 3 );

			case 'MB':
				return (int) pow( 1000, 2 );

			case 'KB':
				return 1000;

			case 'tb':
			case 'TiB':
				return (int) pow( 1024, 4 );

			case 'gb':
			case 'GiB':
				return (int) pow( 1024, 3 );

			case 'mb':
			case 'MiB':
				return (int) pow( 1024, 2 );

			case 'kb':
			case 'KiB':
				return 1024;

			case 'b':
			case 'B':
			default:
				return 1;
		}
	}

	/**
	 * Displays the database table prefix.
	 *
	 * Display the database table prefix, as defined by the database handler's interpretation of the current site.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db prefix
	 *     wp_
	 *
	 * @when after_wp_load
	 */
	public function prefix() {
		global $wpdb;

		WP_CLI::log( $wpdb->prefix );
	}

	/**
	 * Displays an overview of the database.
	 *
	 * Shows the database name, the number of tables and their total size, the
	 * table prefix, the storage engine, character set and collation of the
	 * tables, and whether `mysqlcheck` reports any problems. Engine, charset
	 * and collation read "Mixed" when the tables don't all share the same one.
	 *
	 * Unlike `wp db size` or `wp db prefix`, this doesn't load WordPress, so it
	 * also works before WordPress is installed.
	 *
	 * For SQLite databases, the engine is reported as SQLite, and charset,
	 * collation and check status are not available.
	 *
	 * ## OPTIONS
	 *
	 * [--dbuser=<value>]
	 * : Username to pass to mysql and mysqlcheck. Defaults to DB_USER.
	 *
	 * [--dbpass=<value>]
	 * : Password to pass to mysql and mysqlcheck. Defaults to DB_PASSWORD.
	 *
	 * [--skip-check]
	 * : Don't run `mysqlcheck`, which reads every table and can take a while on large databases.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format. The JSON output lists the total size in bytes.
	 * ---
	 * default: list
	 * options:
	 *   - list
	 *   - json
	 * ---
	 *
	 * [--defaults]
	 * : Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db status
	 *     Database Name:     wordpress_dbase
	 *     Tables:            12
	 *     Total Size:        868.35 KB
	 *     Prefix:            wp_
	 *     Engine:            InnoDB
	 *     Charset:           utf8mb4
	 *     Collation:         utf8mb4_unicode_520_ci
	 *     Check Status:      OK
	 *
	 *     $ wp db status --skip-check --format=json
	 *     {"database":"wordpress_dbase","tables":12,"size":868352,"prefix":"wp_","engine":"InnoDB","charset":"utf8mb4","collation":"utf8mb4_unicode_520_ci","check":"Skipped"}
	 */
	public function status( $_, $assoc_args ) {
		global $table_prefix;

		$format     = Utils\get_flag_value( $assoc_args, 'format', 'list' );
		$skip_check = Utils\get_flag_value( $assoc_args, 'skip-check', false );

		$database = DB_NAME;
		$tables   = 0;
		$prefix   = isset( $table_prefix ) && is_string( $table_prefix ) ? $table_prefix : '';
		$details  = [
			'engine'    => 'N/A',
			'charset'   => 'N/A',
			'collation' => 'N/A',
		];
		$check    = $skip_check ? 'Skipped' : 'N/A';

		$this->maybe_load_sqlite_dropin();

		if ( $this->is_sqlite() ) {
			global $wpdb;

			$db_path           = $this->get_sqlite_db_path();
			$database          = $db_path ? basename( $db_path ) : '';
			$size              = $this->sqlite_size();
			$details['engine'] = 'SQLite';

			if ( isset( $wpdb ) && $wpdb instanceof \WP_SQLite_DB ) {
				$tables = count( $wpdb->get_col( 'SHOW TABLES' ) );
			}
		} else {
			$defaults_flag = $this->get_defaults_flag_string( $assoc_args );
			$mysql_args    = self::get_dbuser_dbpass_args( $assoc_args );

			$query = 'SELECT COUNT(*), COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0), '
				. 'COUNT(DISTINCT ENGINE), MIN(ENGINE), '
				. "COUNT(DISTINCT SUBSTRING_INDEX(TABLE_COLLATION, '_', 1)), MIN(SUBSTRING_INDEX(TABLE_COLLATION, '_', 1)), "
				. 'COUNT(DISTINCT TABLE_COLLATION), MIN(TABLE_COLLATION) '
				. "FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'";

			list( $stdout, $stderr, $exit_code ) = self::run(
				sprintf(
					'%s%s --no-auto-rehash --batch --skip-column-names',
					self::get_escaped_mysql_binary_path(),
					$defaults_flag
				),
				array_merge(
					$mysql_args,
					[
						'database' => DB_NAME,
						'execute'  => $query,
					]
				),
				false
			);

			if ( $exit_code ) {
				WP_CLI::error( 'Could not query the database: ' . trim( $stderr ) );
			}

			$row = array_pad( explode( "\t", trim( $stdout ) ), 8, 'NULL' );

			$tables = (int) $row[0];
			$size   = (int) $row[1];

			$columns = [
				'engine'    => 2,
				'charset'   => 4,
				'collation' => 6,
			];
			foreach ( $columns as $key => $index ) {
				if ( (int) $row[ $index ] > 1 ) {
					$details[ $key ] = 'Mixed';
				} elseif ( '' !== $row[ $index + 1 ] && 'NULL' !== $row[ $index + 1 ] ) {
					$details[ $key ] = $row[ $index + 1 ];
				}
			}

			$check_command = Utils\get_sql_check_command();
			if ( ! $skip_check && '' !== $check_command && $tables > 0 ) {
				list( $stdout, , $exit_code ) = self::run(
					Utils\esc_cmd( '%s' . $defaults_flag . ' %s', $check_command, DB_NAME ),
					array_merge(
						$mysql_args,
						[
							'check'            => true,
							'silent'           => true,
							// A read-only status check must not repair tables, even if an option file enables auto-repair.
							'skip-auto-repair' => true,
						]
					),
					false
				);

				$check = ( 0 === $exit_code && ! preg_match( '/^error\s*:/mi', $stdout ) ) ? 'OK' : 'Error';
			}
		}

		$status = [
			'database'  => $database,
			'tables'    => $tables,
			'size'      => $size,
			'prefix'    => $prefix,
			'engine'    => $details['engine'],
			'charset'   => $details['charset'],
			'collation' => $details['collation'],
			'check'     => $check,
		];

		if ( 'json' === $format ) {
			WP_CLI::line( (string) json_encode( $status ) );
			return;
		}

		$status['size'] = self::format_size_si( $status['size'] );

		$labels = [
			'database'  => 'Database Name',
			'tables'    => 'Tables',
			'size'      => 'Total Size',
			'prefix'    => 'Prefix',
			'engine'    => 'Engine',
			'charset'   => 'Charset',
			'collation' => 'Collation',
			'check'     => 'Check Status',
		];
		foreach ( $labels as $key => $label ) {
			WP_CLI::line( sprintf( '%-18s %s', $label . ':', $status[ $key ] ) );
		}
	}

	/**
	 * Formats a number of bytes with SI units, like `wp db size --human-readable`.
	 *
	 * @param int $bytes Number of bytes.
	 * @return string
	 */
	private static function format_size_si( $bytes ) {
		$sizes = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
		$key   = $bytes > 0 ? (int) min( floor( log( $bytes, 1000 ) ), count( $sizes ) - 1 ) : 0;

		return round( $bytes / pow( 1000, $key ), 2 ) . ' ' . $sizes[ $key ];
	}

	/**
	 * Finds a string in the database.
	 *
	 * Searches through all of the text columns in a selection of database tables for a given string, Outputs colorized references to the string.
	 *
	 * Defaults to searching through all tables registered to $wpdb. On multisite, this default is limited to the tables for the current site.
	 *
	 * ## OPTIONS
	 *
	 * <search>
	 * : String to search for. The search is case-insensitive by default.
	 *
	 * [<tables>...]
	 * : One or more tables to search through for the string.
	 *
	 * [--network]
	 * : Search through all the tables registered to $wpdb in a multisite install.
	 *
	 * [--all-tables-with-prefix]
	 * : Search through all tables that match the registered table prefix, even if not registered on $wpdb. On one hand, sometimes plugins use tables without registering them to $wpdb. On another hand, this could return tables you don't expect. Overrides --network.
	 *
	 * [--all-tables]
	 * : Search through ALL tables in the database, regardless of the prefix, and even if not registered on $wpdb. Overrides --network and --all-tables-with-prefix.
	 *
	 * [--before_context=<num>]
	 * : Number of characters to display before the match.
	 * ---
	 * default: 40
	 * ---
	 *
	 * [--after_context=<num>]
	 * : Number of characters to display after the match.
	 * ---
	 * default: 40
	 * ---
	 *
	 * [--regex]
	 * : Runs the search as a regular expression (without delimiters). The search becomes case-sensitive (i.e. no PCRE flags are added). Delimiters must be escaped if they occur in the expression. Because the search is run on individual columns, you can use the `^` and `$` tokens to mark the start and end of a match, respectively.
	 *
	 * [--regex-flags=<regex-flags>]
	 * : Pass PCRE modifiers to the regex search (e.g. 'i' for case-insensitivity).
	 *
	 * [--regex-delimiter=<regex-delimiter>]
	 * : The delimiter to use for the regex. It must be escaped if it appears in the search string. The default value is the result of `chr(1)`.
	 *
	 * [--table_column_once]
	 * : Output the 'table:column' line once before all matching row lines in the table column rather than before each matching row.
	 *
	 * [--one_line]
	 * : Place the 'table:column' output on the same line as the row id and match ('table:column:id:match'). Overrides --table_column_once.
	 *
	 * [--matches_only]
	 * : Only output the string matches (including context). No 'table:column's or row ids are outputted.
	 *
	 * [--stats]
	 * : Output stats on the number of matches found, time taken, tables/columns/rows searched, tables skipped.
	 *
	 * [--table_column_color=<color_code>]
	 * : Percent color code to use for the 'table:column' output. For a list of available percent color codes, see below. Default '%G' (bright green).
	 *
	 * [--id_color=<color_code>]
	 * : Percent color code to use for the row id output. For a list of available percent color codes, see below. Default '%Y' (bright yellow).
	 *
	 * [--match_color=<color_code>]
	 * : Percent color code to use for the match (unless both before and after context are 0, when no color code is used). For a list of available percent color codes, see below. Default '%3%k' (black on a mustard background).
	 *
	 * [--fields=<fields>]
	 * : Get a specific subset of the fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * The percent color codes available are:
	 *
	 * | Code | Color
	 * | ---- | -----
	 * |  %y  | Yellow (dark) (mustard)
	 * |  %g  | Green (dark)
	 * |  %b  | Blue (dark)
	 * |  %r  | Red (dark)
	 * |  %m  | Magenta (dark)
	 * |  %c  | Cyan (dark)
	 * |  %w  | White (dark) (light gray)
	 * |  %k  | Black
	 * |  %Y  | Yellow (bright)
	 * |  %G  | Green (bright)
	 * |  %B  | Blue (bright)
	 * |  %R  | Red (bright)
	 * |  %M  | Magenta (bright)
	 * |  %C  | Cyan (bright)
	 * |  %W  | White
	 * |  %K  | Black (bright) (dark gray)
	 * |  %3  | Yellow background (dark) (mustard)
	 * |  %2  | Green background (dark)
	 * |  %4  | Blue background (dark)
	 * |  %1  | Red background (dark)
	 * |  %5  | Magenta background (dark)
	 * |  %6  | Cyan background (dark)
	 * |  %7  | White background (dark) (light gray)
	 * |  %0  | Black background
	 * |  %8  | Reverse
	 * |  %U  | Underline
	 * |  %F  | Blink (unlikely to work)
	 *
	 * They can be concatenated. For instance, the default match color of black on a mustard (dark yellow) background `%3%k` can be made black on a bright yellow background with `%Y%0%8`.
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each result:
	 *
	 * * table
	 * * column
	 * * match
	 * * primary_key_name
	 * * primary_key_value
	 *
	 * ## EXAMPLES
	 *
	 *     # Search through the database for the 'wordpress-develop' string
	 *     $ wp db search wordpress-develop
	 *     wp_options:option_value
	 *     1:http://wordpress-develop.dev
	 *     wp_options:option_value
	 *     1:https://example.com/foo
	 *         ...
	 *
	 *     # Search through a multisite database on the subsite 'foo' for the 'example.com' string
	 *     $ wp db search example.com --url=example.com/foo
	 *     wp_2_comments:comment_author_url
	 *     1:https://example.com/
	 *     wp_2_options:option_value
	 *         ...
	 *
	 *     # Search through the database for the 'https?://' regular expression, printing stats.
	 *     $ wp db search 'https?://' --regex --stats
	 *     wp_comments:comment_author_url
	 *     1:https://wordpress.org/
	 *         ...
	 *     Success: Found 99146 matches in 10.752s (10.559s searching). Searched 12 tables, 53 columns, 1358907 rows. 1 table skipped: wp_term_relationships.
	 *
	 *     # SQL search database table 'wp_options' where 'option_name' match 'foo'
	 *     wp db query 'SELECT * FROM wp_options WHERE option_name like "%foo%"' --skip-column-names
	 *     +----+--------------+--------------------------------+-----+
	 *     | 98 | foo_options  | a:1:{s:12:"_multiwidget";i:1;} | yes |
	 *     | 99 | foo_settings | a:0:{}                         | yes |
	 *     +----+--------------+--------------------------------+-----+
	 *
	 *     # SQL search and delete records from database table 'wp_options' where 'option_name' match 'foo'
	 *     wp db query "DELETE from wp_options where option_id in ($(wp db query "SELECT GROUP_CONCAT(option_id SEPARATOR ',') from wp_options where option_name like '%foo%';" --silent --skip-column-names))"
	 *
	 *     # Search for a string and print the result as a table
	 *     $ wp db search https://localhost:8889 --format=table --fields=table,column,match
	 *     +------------+--------------+-----------------------------+
	 *     | table      | column       | match                       |
	 *     +------------+--------------+-----------------------------+
	 *     | wp_options | option_value | https://localhost:8889      |
	 *     | wp_options | option_value | https://localhost:8889      |
	 *     | wp_posts   | guid         | https://localhost:8889/?p=1 |
	 *     | wp_users   | user_url     | https://localhost:8889      |
	 *     +------------+--------------+-----------------------------+
	 *
	 *     # Search for a string and get only the IDs (only works for a single table)
	 *     $ wp db search https://localhost:8889 wp_options --format=ids
	 *     1 2
	 *
	 * @when after_wp_load
	 */
	public function search( $args, $assoc_args ) {
		global $wpdb;

		$start_run_time = microtime( true );

		$search = array_shift( $args );

		$before_context = Utils\get_flag_value( $assoc_args, 'before_context', 40 );
		$before_context = '' === $before_context ? $before_context : (int) $before_context;

		$after_context = Utils\get_flag_value( $assoc_args, 'after_context', 40 );
		$after_context = '' === $after_context ? $after_context : (int) $after_context;

		$default_regex_delimiter = false;
		$regex_flags             = false;
		$regex_delimiter         = '';

		$regex = Utils\get_flag_value( $assoc_args, 'regex', false );
		if ( false !== $regex ) {
			$regex_flags     = Utils\get_flag_value( $assoc_args, 'regex-flags', false );
			$regex_delimiter = Utils\get_flag_value( $assoc_args, 'regex-delimiter', '' );
			if ( '' === $regex_delimiter ) {
				$regex_delimiter         = chr( 1 );
				$default_regex_delimiter = true;
			}
		}

		$colors = self::get_colors(
			$assoc_args,
			[
				'table_column' => '%G',
				'id'           => '%Y',
				'match'        => $before_context || $after_context ? '%3%k' : '',
			]
		);

		$table_column_once = Utils\get_flag_value( $assoc_args, 'table_column_once', false );
		$one_line          = Utils\get_flag_value( $assoc_args, 'one_line', false );
		$matches_only      = Utils\get_flag_value( $assoc_args, 'matches_only', false );
		$stats             = Utils\get_flag_value( $assoc_args, 'stats', false );
		$fields            = Utils\get_flag_value( $assoc_args, 'fields' );
		$format            = Utils\get_flag_value( $assoc_args, 'format' );

		$column_count = 0;
		$row_count    = 0;
		$match_count  = 0;
		$skipped      = [];

		if ( $regex ) {
			// Note the user must escape the delimiter in the search.
			$search_regex = $regex_delimiter . $search . $regex_delimiter;
			if ( $regex_flags ) {
				$search_regex .= $regex_flags;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unsure why this is needed, leaving in for now.
			if ( false === @preg_match( $search_regex, '' ) ) {
				if ( $default_regex_delimiter ) {
					$flags_msg = $regex_flags ? "flags '$regex_flags'" : 'no flags';
					$msg       = "The regex pattern '$search' with default delimiter 'chr(1)' and {$flags_msg} fails.";
				} else {
					$msg = "The regex '$search_regex' fails.";
				}
				WP_CLI::error( $msg );
			}
		} else {
			$search_regex    = '#' . preg_quote( $search, '#' ) . '#i';
			$esc_like_search = '%' . Utils\esc_like( $search ) . '%';
		}

		$encoding = false;
		if ( 0 === strpos( $wpdb->charset, self::ENCODING_UTF8 ) ) {
			$encoding = 'UTF-8';
		}

		$tables = Utils\wp_get_table_names( $args, $assoc_args );

		$search_results = [];
		$is_sqlite      = $this->is_sqlite();

		$start_search_time = microtime( true );

		foreach ( $tables as $table ) {
			list( $primary_keys, $text_columns, $all_columns ) = self::get_columns( $table );
			if ( ! $all_columns ) {
				WP_CLI::error( "No such table '$table'." );
			}
			if ( ! $text_columns ) {
				if ( $stats ) {
					$skipped[] = $table;
					// Don't bother warning for term relationships (which is just 3 int columns) or SQLite.
				} elseif ( ! preg_match( '/_term_relationships$/', $table ) && ! $is_sqlite ) {
					WP_CLI::warning( $primary_keys ? "No text columns for table '$table' - skipped." : "No primary key or text columns for table '$table' - skipped." );
				}
				continue;
			}
			$table_sql     = self::esc_sql_ident( $table );
			$column_count += count( $text_columns );
			if ( ! $primary_keys ) {
				WP_CLI::warning( "No primary key for table '$table'. No row ids will be outputted." );
				$primary_key     = '';
				$primary_key_sql = '';
			} else {
				$primary_key     = array_shift( $primary_keys );
				$primary_key_sql = self::esc_sql_ident( $primary_key ) . ', ';
			}

			foreach ( $text_columns as $column ) {
				$column_sql = self::esc_sql_ident( $column );
				if ( $regex ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Escaped through esc_sql_ident/esc_like.
					$results = $wpdb->get_results( "SELECT {$primary_key_sql}{$column_sql} FROM {$table_sql}" );
				} else {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Escaped through esc_sql_ident/esc_like.
					$results = $wpdb->get_results( $wpdb->prepare( "SELECT {$primary_key_sql}{$column_sql} FROM {$table_sql} WHERE {$column_sql} LIKE %s;", $esc_like_search ) );
				}
				if ( $results ) {
					$row_count                  += count( $results );
					$table_column_val            = $colors['table_column'][0] . "{$table}:{$column}" . $colors['table_column'][1];
					$outputted_table_column_once = false;
					foreach ( $results as $result ) {
						$col_val = $result->$column;
						if ( preg_match_all( $search_regex, $col_val, $matches, PREG_OFFSET_CAPTURE ) ) {
							if ( ! $format && ! $matches_only && ( ! $table_column_once || ! $outputted_table_column_once ) && ! $one_line ) {
								WP_CLI::log( $table_column_val );
								$outputted_table_column_once = true;
							}
							$pk_val = $primary_key ? ( $colors['id'][0] . $result->$primary_key . $colors['id'][1] . ':' ) : '';

							$bits         = [];
							$col_encoding = $encoding;
							if ( ! $col_encoding && ( $before_context || $after_context ) && function_exists( 'mb_detect_encoding' ) ) {
								$col_encoding = mb_detect_encoding( $col_val, null, true /*strict*/ );
							}
							$append_next = false;
							$last_offset = 0;
							$match_cnt   = count( $matches[0] );
							for ( $i = 0; $i < $match_cnt; $i++ ) {
								$match           = $matches[0][ $i ][0];
								$offset          = $matches[0][ $i ][1];
								$log             = $colors['match'][0] . $match . $colors['match'][1];
								$before          = '';
								$after           = '';
								$after_shortened = false;

								// Offsets are in bytes, so need to use `strlen()` and `substr()` before using `safe_substr()`.
								if ( $before_context && $offset && ! $append_next ) {
									$before = self::get_before_context( $col_val, $last_offset, $offset, $before_context, $col_encoding );
								}
								if ( $after_context ) {
									$end_offset = $offset + strlen( $match );
									$after      = self::get_after_context( $col_val, $end_offset, $after_context, $col_encoding );
									// To lessen context duplication in output, shorten the after context if it overlaps with the next match.
									if ( $i + 1 < $match_cnt && $end_offset + strlen( $after ) > $matches[0][ $i + 1 ][1] ) {
										$after           = substr( $after, 0, $matches[0][ $i + 1 ][1] - $end_offset );
										$after_shortened = true;
										// On the next iteration, will append with no before context.
									}
								}
								if ( $append_next ) {
									$cnt               = count( $bits );
									$bits[ $cnt - 1 ] .= $log . $after;
								} else {
									$bits[] = $before . $log . $after;
								}
								$append_next = $after_shortened;
								$last_offset = $offset;
							}
							$match_count += $match_cnt;
							$col_val      = implode( ' [...] ', $bits );

							if ( $format ) {
								$search_results[] = [
									'table'             => $table,
									'column'            => $column,
									// Remove the colors for the format output.
									'match'             => str_replace(
										[ $colors['match'][0], $colors['match'][1] ],
										[ '','' ],
										$col_val
									),
									'primary_key_name'  => $primary_key,
									'primary_key_value' => $result->$primary_key,
								];
							} else {
								WP_CLI::log( $matches_only ? $col_val : ( $one_line ? "{$table_column_val}:{$pk_val}{$col_val}" : "{$pk_val}{$col_val}" ) );
							}
						}
					}
				}
			}
		}

		if ( $format ) {
			$formatter_args   = [
				'format' => $format,
			];
			$formatter_fields = [ 'table', 'column', 'match', 'primary_key_name', 'primary_key_value' ];

			if ( $fields ) {
				$fields           = explode( ',', $assoc_args['fields'] );
				$formatter_fields = array_values( array_intersect( $formatter_fields, $fields ) );
			}

			if ( in_array( $format, [ 'ids', 'count' ], true ) ) {
				if ( count( $tables ) > 1 ) {
					WP_CLI::error( "The \"{$format}\" format can only be used for a single table." );
				}
				$search_results = array_column( $search_results, 'primary_key_value' );
			}

			$formatter = new Formatter( $formatter_args, $formatter_fields );
			$formatter->display_items( $search_results );
		}

		if ( $stats ) {
			$table_count   = count( $tables );
			$skipped_count = count( $skipped );
			$match_str     = 1 === $match_count ? 'match' : 'matches';
			$table_str     = 1 === $table_count ? 'table' : 'tables';
			$column_str    = 1 === $column_count ? 'column' : 'columns';
			$row_str       = 1 === $row_count ? 'row' : 'rows';
			$skipped_str   = 1 === $skipped_count ? 'table skipped' : 'tables skipped';
			if ( 0 !== $skipped_count ) {
				$skipped_str .= ': ' . implode( ', ', $skipped );
			}
			$end_time    = microtime( true );
			$run_time    = $end_time - $start_run_time;
			$search_time = $end_time - $start_search_time;
			$stats_msg   = sprintf(
				'Found %d %s in %.3fs (%.3fs searching). Searched %d %s, %d %s, %d %s. %d %s.',
				$match_count,
				$match_str,
				$run_time,
				$search_time,
				$table_count,
				$table_str,
				$column_count,
				$column_str,
				$row_count,
				$row_str,
				$skipped_count,
				$skipped_str
			);
			WP_CLI::success( $stats_msg );
		}
	}

	/**
	 * Displays information about a given table.
	 *
	 * ## OPTIONS
	 *
	 * <table>
	 * : Name of the database table.
	 *
	 * [--format]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp db columns wp_posts
	 *     +-----------------------+---------------------+------+-----+---------------------+----------------+
	 *     |         Field         |        Type         | Null | Key |       Default       |     Extra      |
	 *     +-----------------------+---------------------+------+-----+---------------------+----------------+
	 *     | ID                    | bigint(20) unsigned | NO   | PRI |                     | auto_increment |
	 *     | post_author           | bigint(20) unsigned | NO   | MUL | 0                   |                |
	 *     | post_date             | datetime            | NO   |     | 0000-00-00 00:00:00 |                |
	 *     | post_date_gmt         | datetime            | NO   |     | 0000-00-00 00:00:00 |                |
	 *     | post_content          | longtext            | NO   |     |                     |                |
	 *     | post_title            | text                | NO   |     |                     |                |
	 *     | post_excerpt          | text                | NO   |     |                     |                |
	 *     | post_status           | varchar(20)         | NO   |     | publish             |                |
	 *     | comment_status        | varchar(20)         | NO   |     | open                |                |
	 *     | ping_status           | varchar(20)         | NO   |     | open                |                |
	 *     | post_password         | varchar(255)        | NO   |     |                     |                |
	 *     | post_name             | varchar(200)        | NO   | MUL |                     |                |
	 *     | to_ping               | text                | NO   |     |                     |                |
	 *     | pinged                | text                | NO   |     |                     |                |
	 *     | post_modified         | datetime            | NO   |     | 0000-00-00 00:00:00 |                |
	 *     | post_modified_gmt     | datetime            | NO   |     | 0000-00-00 00:00:00 |                |
	 *     | post_content_filtered | longtext            | NO   |     |                     |                |
	 *     | post_parent           | bigint(20) unsigned | NO   | MUL | 0                   |                |
	 *     | guid                  | varchar(255)        | NO   |     |                     |                |
	 *     | menu_order            | int(11)             | NO   |     | 0                   |                |
	 *     | post_type             | varchar(20)         | NO   | MUL | post                |                |
	 *     | post_mime_type        | varchar(100)        | NO   |     |                     |                |
	 *     | comment_count         | bigint(20)          | NO   |     | 0                   |                |
	 *     +-----------------------+---------------------+------+-----+---------------------+----------------+
	 *
	 * @when after_wp_load
	 */
	public function columns( $args, $assoc_args ) {
		global $wpdb;

		$format = Utils\get_flag_value( $assoc_args, 'format' );

		Utils\wp_get_table_names( [ $args[0] ], [ 'all-tables' => true ] );

		$columns = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Asserted to be a valid table name through wp_get_table_names.
			'SHOW COLUMNS FROM ' . $args[0]
		);

		$formatter_fields = [ 'Field', 'Type', 'Null', 'Key', 'Default', 'Extra' ];

		$formatter_args = [
			'format' => $format,
		];

		$formatter = new Formatter( $formatter_args, $formatter_fields );
		$formatter->display_items( $columns );
	}

	private static function get_create_query() {

		$create_query = sprintf( 'CREATE DATABASE %s', self::esc_sql_ident( DB_NAME ) );
		if ( defined( 'DB_CHARSET' ) && constant( 'DB_CHARSET' ) ) {
			$create_query .= sprintf( ' DEFAULT CHARSET %s', self::esc_sql_ident( DB_CHARSET ) );
		}
		if ( defined( 'DB_COLLATE' ) && constant( 'DB_COLLATE' ) ) {
			$create_query .= sprintf( ' DEFAULT COLLATE %s', self::esc_sql_ident( DB_COLLATE ) );
		}
		return $create_query;
	}

	/**
	 * Run a single query via the 'mysql' binary.
	 *
	 * This includes the necessary setup to make sure the queries behave similar
	 * to what WPDB produces.
	 *
	 * @param string $query      Query to execute.
	 * @param array  $assoc_args Optional. Associative array of arguments.
	 */
	protected function run_query( $query, $assoc_args = [] ) {
		WP_CLI::debug( "Query: {$query}", 'db' );

		$mysql_args = array_merge(
			self::get_dbuser_dbpass_args( $assoc_args ),
			self::get_mysql_args( $assoc_args )
		);

		// Adapt the session SQL mode to be WordPress-compatible via --init-command,
		// so it runs on connect before the query, composes with any caller-provided
		// --init-command, and needs no separate probe connection.
		$this->apply_sql_mode_compat_init_command( $mysql_args, $assoc_args );

		self::run(
			sprintf(
				'%s%s --no-auto-rehash',
				self::get_escaped_mysql_binary_path(),
				$this->get_defaults_flag_string( $assoc_args )
			),
			array_merge( [ 'execute' => $query ], $mysql_args )
		);
	}

	/**
	 * Run a MySQL command and optionally return the output.
	 *
	 * @param string $cmd           Command to run.
	 * @param array  $assoc_args    Optional. Associative array of arguments to
	 *                              use.
	 * @param bool   $send_to_shell Optional. Whether to send STDOUT and STDERR
	 *                              immediately to the shell. Defaults to true.
	 * @param bool   $interactive   Optional. Whether MySQL is meant to be
	 *                              executed as an interactive process. Defaults
	 *                              to false.
	 *
	 * @return array {
	 *     Associative array containing STDOUT and STDERR output.
	 *
	 *     @type string $stdout    Output that was sent to STDOUT.
	 *     @type string $stderr    Output that was sent to STDERR.
	 *     @type int    $exit_code Exit code of the process.
	 * }
	 */
	private static function run( $cmd, $assoc_args = [], $send_to_shell = true, $interactive = false ) {
		$required = [
			'host' => DB_HOST,
			'user' => DB_USER,
			'pass' => DB_PASSWORD,
		];

		if ( ! isset( $assoc_args['default-character-set'] )
			&& defined( 'DB_CHARSET' ) && constant( 'DB_CHARSET' ) ) {
			$required['default-character-set'] = constant( 'DB_CHARSET' );
		}

		// Using 'dbuser' as option name to workaround clash with WP-CLI's global WP 'user' parameter, with 'dbpass' also available for tidiness.
		if ( isset( $assoc_args['dbuser'] ) ) {
			$required['user'] = $assoc_args['dbuser'];
			unset( $assoc_args['dbuser'] );
		}
		if ( isset( $assoc_args['dbpass'] ) ) {
			$required['pass'] = $assoc_args['dbpass'];
			unset( $assoc_args['dbpass'], $assoc_args['password'] );
		}

		// MariaDB 11.4 enables TLS server certificate verification by default. WP-CLI
		// connects the same way WordPress does, which does not verify the certificate,
		// and against MariaDB's auto-generated self-signed certificate verification
		// either just warns on STDERR that it disabled itself or fails outright. Opt out
		// explicitly to keep the previous behaviour, unless the user asked to verify.
		if ( 'mariadb' === Utils\get_db_type()
			&& ! isset( $assoc_args['ssl-verify-server-cert'] )
			&& ! isset( $assoc_args['skip-ssl-verify-server-cert'] ) ) {
			$required['skip-ssl-verify-server-cert'] = true;
		}

		$final_args = array_merge( $required, $assoc_args );

		// Filter out empty string values to avoid passing empty parameters to MySQL commands
		// which can cause errors like "Character set '' is not a compiled character set".
		// However, keep empty strings for credential options like 'user' and 'pass' so that
		// an explicitly empty value is not silently converted into an omitted parameter.
		$final_args = array_filter(
			$final_args,
			static function ( $value, $key ) {
				// Always drop null values.
				if ( null === $value ) {
					return false;
				}

				// Preserve explicitly empty credential arguments.
				if ( '' === $value && in_array( $key, [ 'user', 'pass' ], true ) ) {
					return true;
				}

				// For all other options, filter out empty strings.
				return '' !== $value;
			},
			ARRAY_FILTER_USE_BOTH
		);

		// Adapt ordering of arguments.
		uksort(
			$final_args,
			static function ( $a, $b ) {
				if ( 'force' === $a ) {
					return 1;
				} elseif ( 'force' === $b ) {
					return -1;
				} else {
					return 0;
				}
			}
		);

		return Utils\run_mysql_command( $cmd, $final_args, null, $send_to_shell, $interactive );
	}

	/**
	 * Helper to pluck 'dbuser' and 'dbpass' from associative args array.
	 *
	 * @param array $assoc_args Associative args array.
	 * @return array Array with `dbuser' and 'dbpass' set if in passed-in associative args array.
	 */
	private static function get_dbuser_dbpass_args( $assoc_args ) {
		$mysql_args = [];
		$dbuser     = Utils\get_flag_value( $assoc_args, 'dbuser' );
		if ( null !== $dbuser ) {
			$mysql_args['dbuser'] = $dbuser;
		}
		$dbpass = Utils\get_flag_value( $assoc_args, 'dbpass' );
		if ( null !== $dbpass ) {
			$mysql_args['dbpass'] = $dbpass;
		}
		return $mysql_args;
	}

	/**
	 * Extracts the leading context before a match without passing arbitrarily large prefixes
	 * through `\cli\safe_substr()`, which can exhaust memory when `ext-intl` is unavailable.
	 *
	 * @param string      $col_val        Full column value.
	 * @param int         $last_offset    Byte offset of the previous match (lower bound).
	 * @param int         $offset         Byte offset of the current match (upper bound).
	 * @param int         $before_context Number of characters of context to return.
	 * @param string|bool $encoding       Detected or configured character encoding.
	 * @return string
	 */
	private static function get_before_context( $col_val, $last_offset, $offset, $before_context, $encoding ) {
		$before_len = $offset - $last_offset;

		if ( 'UTF-8' === $encoding && $before_context > 0 && $before_len > 16384 ) {
			$window = max( $before_context * 64, 16384 );

			while ( $window < $before_len ) {
				$slice_start = $offset - $window;

				// Advance past any UTF-8 continuation bytes so the slice starts on a valid codepoint boundary.
				while ( $slice_start < $offset && 0x80 === ( ord( $col_val[ $slice_start ] ) & 0xC0 ) ) {
					++$slice_start;
				}

				if ( $slice_start < $offset ) {
					$slice = substr( $col_val, $slice_start, $offset - $slice_start );

					// Require strictly more graphemes than requested so any grapheme split at $slice_start is excluded.
					if ( \cli\safe_strlen( $slice, $encoding ) > $before_context ) {
						return (string) \cli\safe_substr( $slice, -$before_context, null, false, $encoding );
					}
				}

				$window *= 2;
			}
		}

		return (string) \cli\safe_substr( substr( $col_val, $last_offset, $before_len ), -$before_context, null, false, $encoding );
	}

	/**
	 * Extracts the trailing context after a match without passing arbitrarily large suffixes
	 * through `\cli\safe_substr()`, which can exhaust memory when `ext-intl` is unavailable.
	 *
	 * @param string      $col_val       Full column value.
	 * @param int         $end_offset    Byte offset immediately after the current match.
	 * @param int         $after_context Number of characters of context to return.
	 * @param string|bool $encoding      Detected or configured character encoding.
	 * @return string
	 */
	private static function get_after_context( $col_val, $end_offset, $after_context, $encoding ) {
		$total_len = strlen( $col_val );
		$after_len = $total_len - $end_offset;

		if ( 'UTF-8' === $encoding && $after_context > 0 && $after_len > 16384 ) {
			$window = max( $after_context * 64, 16384 );

			while ( $window < $after_len ) {
				$slice_end = $end_offset + $window;

				// Rewind past any trailing UTF-8 continuation bytes, then drop the lead byte of an incomplete sequence.
				if ( $slice_end < $total_len && 0x80 === ( ord( $col_val[ $slice_end ] ) & 0xC0 ) ) {
					while ( $slice_end > $end_offset && 0x80 === ( ord( $col_val[ $slice_end - 1 ] ) & 0xC0 ) ) {
						--$slice_end;
					}
					if ( $slice_end > $end_offset ) {
						--$slice_end;
					}
				}

				if ( $slice_end > $end_offset ) {
					$slice = substr( $col_val, $end_offset, $slice_end - $end_offset );

					// Require at least two graphemes beyond $after_context so the last included grapheme is complete.
					if ( \cli\safe_strlen( $slice, $encoding ) > $after_context + 1 ) {
						return (string) \cli\safe_substr( $slice, 0, $after_context, false, $encoding );
					}
				}

				$window *= 2;
			}
		}

		return (string) \cli\safe_substr( substr( $col_val, $end_offset ), 0, $after_context, false, $encoding );
	}

	/**
	 * Gets the column names of a db table differentiated into key columns and text columns and all columns.
	 *
	 * @param string $table The table name.
	 * @return array{0: string[], 1: string[], 2: string[]} A 3 element array consisting of an array of primary key column names, an array of text column names, and an array containing all column names.
	 */
	private static function get_columns( $table ) {
		global $wpdb;

		$table_sql       = self::esc_sql_ident( $table );
		$primary_keys    = [];
		$text_columns    = [];
		$all_columns     = [];
		$suppress_errors = $wpdb->suppress_errors();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Escaped through esc_sql_ident/esc_like.
		$results = $wpdb->get_results( "DESCRIBE $table_sql" );
		if ( $results ) {
			foreach ( $results as $col ) {
				// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Property names come from database.
				if ( 'PRI' === $col->Key ) {
					$primary_keys[] = $col->Field;
				}
				if ( self::is_text_col( $col->Type ) ) {
					$text_columns[] = $col->Field;
				}
				$all_columns[] = $col->Field;
				// phpcs:enable
			}
		}
		$wpdb->suppress_errors( $suppress_errors );
		return [ $primary_keys, $text_columns, $all_columns ];
	}

	/**
	 * Determines whether a column is considered text or not.
	 *
	 * @param string $type Column type.
	 * @return bool True if text column, false otherwise.
	 */
	private static function is_text_col( $type ) {
		foreach ( [ 'text', 'varchar' ] as $token ) {
			if ( false !== strpos( $type, $token ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Escapes (backticks) MySQL identifiers (aka schema object names) - i.e. column names, table names, and database/index/alias/view etc names.
	 * See https://dev.mysql.com/doc/refman/5.5/en/identifiers.html
	 *
	 * @param string|array $idents A single identifier or an array of identifiers.
	 * @return string|array An escaped string if given a string, or an array of escaped strings if given an array of strings.
	 *
	 * @phpstan-return ($idents is string ? string : array)
	 */
	private static function esc_sql_ident( $idents ) {
		$backtick = static function ( $v ) {
			// Escape any backticks in the identifier by doubling.
			return '`' . str_replace( '`', '``', $v ) . '`';
		};
		if ( is_string( $idents ) ) {
			return $backtick( $idents );
		}
		return array_map( $backtick, $idents );
	}

	/**
	 * Gets the color codes from the options if any, and returns the passed in array colorized with 2 elements per entry, a color code (or '') and a reset (or '').
	 *
	 * @param array $assoc_args The associative argument array passed to the command.
	 * @param array $colors Array of default percent color code strings keyed by the 3 color contexts 'table_column', 'id', 'match'.
	 * @return array Array containing 3 2-element arrays.
	 */
	private function get_colors( $assoc_args, $colors ) {
		$color_reset = WP_CLI::colorize( '%n' );

		$color_codes = implode(
			'',
			array_map(
				function ( $v ) {
					return substr( $v, 1 );
				},
				array_keys( \cli\Colors::getColors() )
			)
		);

		$color_codes_regex = '/^(?:%[' . $color_codes . '])*$/';

		foreach ( array_keys( $colors ) as $color_col ) {
			$col_color_flag = Utils\get_flag_value( $assoc_args, $color_col . '_color', false );
			if ( false !== $col_color_flag ) {
				if ( ! preg_match( $color_codes_regex, $col_color_flag, $matches ) ) {
					WP_CLI::warning( "Unrecognized percent color code '$col_color_flag' for '{$color_col}_color'." );
				} else {
					$colors[ $color_col ] = $matches[0];
				}
			}
			$colors[ $color_col ] = $colors[ $color_col ] ? [ WP_CLI::colorize( $colors[ $color_col ] ), $color_reset ] : [ '', '' ];
		}

		return $colors;
	}

	/**
	 * Helper to pluck `mysql` options from associative args array.
	 *
	 * @param array $assoc_args Associative args array.
	 * @return array Array with `mysql` options set if in passed-in associative args array.
	 */
	private static function get_mysql_args( $assoc_args ) {

		$allowed_mysql_options = [
			'auto-rehash',
			'auto-vertical-output',
			'batch',
			'binary-as-hex',
			'binary-mode',
			'bind-address',
			'character-sets-dir',
			'column-names',
			'column-type-info',
			'comments',
			'compress',
			'connect-expired-password',
			'connect_timeout',
			'database',
			'debug',
			'debug-check',
			'debug-info',
			'default-auth',
			'default-character-set',
			'defaults-extra-file',
			'defaults-file',
			'defaults-group-suffix',
			'delimiter',
			'enable-cleartext-plugin',
			'execute',
			'force',
			'get-server-public-key',
			'help',
			'histignore',
			'host',
			'html',
			'ignore-spaces',
			'init-command',
			'line-numbers',
			'local-infile',
			'login-path',
			'max_allowed_packet',
			'max_join_size',
			'named-commands',
			'net_buffer_length',
			'no-beep',
			'one-database',
			'pager',
			'pipe',
			'plugin-dir',
			'port',
			'print-defaults',
			'protocol',
			'quick',
			'raw',
			'reconnect',
			'i-am-a-dummy',
			'safe-updates',
			'secure-auth',
			'select_limit',
			'server-public-key-path',
			'shared-memory-base-name',
			'show-warnings',
			'sigint-ignore',
			'silent',
			'skip-auto-rehash',
			'skip-column-names',
			'skip-line-numbers',
			'skip-named-commands',
			'skip-pager',
			'skip-reconnect',
			'skip-ssl',
			'skip-ssl-verify-server-cert',
			'socket',
			'ssl',
			'ssl-ca',
			'ssl-capath',
			'ssl-cert',
			'ssl-cipher',
			'ssl-crl',
			'ssl-crlpath',
			'ssl-fips-mode',
			'ssl-key',
			'ssl-mode',
			'ssl-verify-server-cert',
			'syslog',
			'table',
			'tee',
			'tls-version',
			'unbuffered',
			'verbose',
			'version',
			'vertical',
			'wait',
			'xml',
		];

		$mysql_args = [];

		foreach ( $assoc_args as $mysql_option_key => $mysql_option_value ) {
			// Check flags to make sure they only contain valid options.
			if ( in_array( $mysql_option_key, $allowed_mysql_options, true ) && ! empty( $mysql_option_value ) ) {
				$mysql_args[ $mysql_option_key ] = $mysql_option_value;
			}
		}

		return $mysql_args;
	}

	/**
	 * Writes out the `--no-defaults` flag for MySQL commands unless the --defaults flag is specified for the WP_CLI command.
	 *
	 * @param array $assoc_args Associative args array.
	 * @return string Either the '--no-defaults' flag for use in the command or an empty string.
	 */
	protected function get_defaults_flag_string( &$assoc_args ) {

		$flag_string = ' --no-defaults';

		if ( array_key_exists( 'defaults', $assoc_args ) ) {

			if ( true === Utils\get_flag_value( $assoc_args, 'defaults' ) ) {
				$flag_string = '';
			}

			unset( $assoc_args['defaults'] );

		}

		return $flag_string;
	}

	/**
	 * Get the statement that strips the SQL modes incompatible with WordPress
	 * from the current session.
	 *
	 * The statement is applied on the same connection as the import or query via
	 * the MySQL client's `--init-command`, so it runs on connect before any SQL is
	 * read. Imports and queries therefore behave like WordPress Core (which
	 * disables these modes in `wpdb`), including when a dump is streamed from
	 * STDIN. Unlike the previous implementation, no separate connection is opened
	 * to first discover the current modes, so it works regardless of the
	 * connection options in play (custom `--host`, `--defaults`, SSL/TLS,
	 * sockets, ...).
	 *
	 * Returns an empty string when the `--skip-sql-mode-compat` flag is set.
	 *
	 * @see https://github.com/WordPress/wordpress-develop/blob/5.4.0/src/wp-includes/wp-db.php#L559-L572
	 *
	 * @param array $assoc_args The associative argument array passed to the command.
	 * @return string SQL statement that sets a WordPress-compatible SQL mode, or an
	 *                empty string.
	 */
	protected function get_sql_mode_compat_statement( $assoc_args = [] ) {
		if ( Utils\get_flag_value( $assoc_args, 'skip-sql-mode-compat', false ) ) {
			return '';
		}

		// Strip the incompatible modes from the session mode list. Each mode is
		// wrapped in commas so that it only matches as a whole token and never as
		// a substring -- stripping `ANSI` must not turn `ANSI_QUOTES` into
		// `_QUOTES`, for example.
		$expression = "CONCAT( ',', @@SESSION.sql_mode, ',' )";
		foreach ( $this->sql_incompatible_modes as $mode ) {
			$expression = sprintf( "REPLACE( %s, ',%s,', ',' )", $expression, $mode );
		}

		return sprintf( "SET SESSION sql_mode = TRIM( BOTH ',' FROM %s )", $expression );
	}

	/**
	 * Applies the WordPress SQL-mode compatibility statement to the MySQL client
	 * arguments via `--init-command`, so it runs on connect before any SQL is read.
	 *
	 * If the caller already supplied their own `--init-command` (via the CLI or an
	 * option file), the compatibility statement is composed with it as a single
	 * multi-statement `--init-command` value -- the compatibility statement first,
	 * the caller's command second -- rather than dropping either one. A caller that
	 * re-sets `sql_mode` in their own command therefore still wins (last statement
	 * takes effect), while the compatibility statement is guaranteed to run.
	 *
	 * Running both statements from a single `--init-command` value works across
	 * every targeted client (mysql 5.6/5.7/8.0/8.4 and mariadb). The newer
	 * `--init-command-add` option is only available on mysql 8.4+, so it is not
	 * used here.
	 *
	 * Does nothing when compatibility is disabled via `--skip-sql-mode-compat`.
	 *
	 * @param array $mysql_args MySQL client arguments, passed by reference.
	 * @param array $assoc_args The associative argument array passed to the command.
	 */
	protected function apply_sql_mode_compat_init_command( &$mysql_args, $assoc_args ) {
		$sql_mode_compat = $this->get_sql_mode_compat_statement( $assoc_args );
		if ( '' === $sql_mode_compat ) {
			return;
		}

		if ( isset( $mysql_args['init-command'] ) && '' !== trim( (string) $mysql_args['init-command'] ) ) {
			$mysql_args['init-command'] = $sql_mode_compat . '; ' . $mysql_args['init-command'];
		} else {
			$mysql_args['init-command'] = $sql_mode_compat;
		}
	}

	/**
	 * Get the path to the mysql or mariadb binary, escaped for use in a shell command.
	 *
	 * The path may contain spaces (e.g. `C:\Program Files\...`), so it must not be used unescaped.
	 *
	 * @return string Escaped binary path.
	 */
	private static function get_escaped_mysql_binary_path() {
		return escapeshellarg( Utils\get_mysql_binary_path() );
	}

	/**
	 * Check if the mysql or mariadb binary is available.
	 *
	 * @return bool True if the binary is available, false otherwise.
	 */
	protected function is_mysql_binary_available() {
		static $available = null;

		if ( null === $available ) {
			$path = Utils\get_mysql_binary_path();
			if ( '' === $path ) {
				$available = false;
			} else {
				$result    = \WP_CLI\Process::create( escapeshellarg( $path ) . ' --version', null, null )->run();
				$available = 0 === $result->return_code;
			}
		}

		return $available;
	}

	/**
	 * Load WordPress's wpdb if not already available.
	 *
	 * Loads the minimal required WordPress files to make $wpdb available,
	 * including any db.php drop-in (e.g., HyperDB or other custom drivers).
	 *
	 * @param array $assoc_args Optional. Associative arguments containing db credentials.
	 */
	protected function maybe_load_wpdb( $assoc_args = [] ) {
		global $wpdb;

		$default_user = defined( 'DB_USER' ) ? DB_USER : '';
		$default_pass = defined( 'DB_PASSWORD' ) ? DB_PASSWORD : '';
		$default_name = defined( 'DB_NAME' ) ? DB_NAME : '';
		$default_host = defined( 'DB_HOST' ) ? DB_HOST : '';

		$db_user = Utils\get_flag_value( $assoc_args, 'dbuser', Utils\get_flag_value( $assoc_args, 'user', $default_user ) );
		$db_pass = Utils\get_flag_value( $assoc_args, 'dbpass', Utils\get_flag_value( $assoc_args, 'password', Utils\get_flag_value( $assoc_args, 'pass', $default_pass ) ) );
		$db_name = Utils\get_flag_value( $assoc_args, 'dbname', Utils\get_flag_value( $assoc_args, 'database', $default_name ) );
		$db_host = Utils\get_flag_value( $assoc_args, 'dbhost', Utils\get_flag_value( $assoc_args, 'host', $default_host ) );
		$db_host = self::apply_port_and_socket( is_string( $db_host ) ? $db_host : '', $assoc_args );

		$has_custom_credentials = (
			( $default_user !== $db_user ) ||
			( $default_pass !== $db_pass ) ||
			( $default_name !== $db_name ) ||
			( $default_host !== $db_host )
		);

		if ( isset( $wpdb ) && $wpdb instanceof wpdb && ! $has_custom_credentials ) {
			return;
		}

		if ( ! defined( 'WPINC' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
			define( 'WPINC', 'wp-includes' );
		}

		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
		}

		$wpdb_file = file_exists( ABSPATH . WPINC . '/class-wpdb.php' )
			? ABSPATH . WPINC . '/class-wpdb.php'
			: ABSPATH . WPINC . '/wp-db.php';

		// Load prerequisite WordPress files if not already loaded.
		$required_files = [
			ABSPATH . WPINC . '/load.php',
			ABSPATH . WPINC . '/compat.php',
			ABSPATH . WPINC . '/functions.php',
			ABSPATH . WPINC . '/plugin.php',
			ABSPATH . WPINC . '/class-wp-error.php',
			$wpdb_file,
		];

		foreach ( $required_files as $required_file ) {
			if ( file_exists( $required_file ) ) {
				require_once $required_file;
			}
		}

		// Load db.php drop-in if it exists (e.g., HyperDB or other custom drivers).
		$db_dropin_path = WP_CONTENT_DIR . '/db.php';
		if ( file_exists( $db_dropin_path ) && ! $this->is_sqlite() && ! $has_custom_credentials ) {
			require_once $db_dropin_path;
		}

		// If $wpdb is still not set or custom credentials were supplied, create a new instance using the DB credentials.
		if ( ( ! isset( $GLOBALS['wpdb'] ) || ! ( $GLOBALS['wpdb'] instanceof wpdb ) || $has_custom_credentials ) && class_exists( 'wpdb' ) ) {
			$table_prefix = isset( $GLOBALS['table_prefix'] ) && is_string( $GLOBALS['table_prefix'] ) ? $GLOBALS['table_prefix'] : 'wp_';
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wpdb = new wpdb( $db_user, $db_pass, $db_name, $db_host );
			$wpdb->set_prefix( $table_prefix );
		}
	}

	/**
	 * Applies the `--port` and `--socket` arguments to a database host.
	 *
	 * wpdb only takes a host string, so a port or socket passed as an argument
	 * replaces the one in DB_HOST, in the `host:port:/socket` form wpdb parses.
	 *
	 * @param string $host       Database host, e.g. from DB_HOST.
	 * @param array  $assoc_args Associative arguments.
	 * @return string Database host with the port and socket applied.
	 */
	private static function apply_port_and_socket( $host, $assoc_args ) {
		$port   = Utils\get_flag_value( $assoc_args, 'port', null );
		$socket = Utils\get_flag_value( $assoc_args, 'socket', null );

		if ( ( null === $port || true === $port ) && ( null === $socket || true === $socket ) ) {
			return $host;
		}

		// Strip any port and socket from the host, keeping IPv6 addresses in brackets intact.
		if ( preg_match( '/^(\[[^\]]*\])/', $host, $matches ) ) {
			$host = $matches[1];
		} else {
			$host = (string) preg_replace( '/:.*$/', '', $host );
		}

		if ( '' === $host ) {
			$host = 'localhost';
		}

		if ( is_scalar( $port ) && true !== $port && '' !== (string) $port ) {
			$host .= ':' . $port;
		}

		if ( is_scalar( $socket ) && true !== $socket && '' !== (string) $socket ) {
			$host .= ':' . $socket;
		}

		return $host;
	}

	/**
	 * Escapes a value for the tab-separated output of the query fallback.
	 *
	 * Mirrors the mysql client's batch output: tabs, newlines, NUL bytes and
	 * backslashes are escaped, so a value can't break up fields or rows.
	 *
	 * @param string $value Value to escape.
	 * @return string Escaped value.
	 */
	private static function escape_tsv_value( $value ) {
		return strtr(
			$value,
			[
				'\\' => '\\\\',
				"\t" => '\\t',
				"\n" => '\\n',
				"\0" => '\\0',
			]
		);
	}

	/**
	 * Execute a query against the database using wpdb.
	 *
	 * Used as a fallback when the mysql/mariadb binary is not available.
	 * Outputs results in the same tab-separated format as the mysql binary.
	 *
	 * @param string $query      SQL query to execute.
	 * @param array  $assoc_args Associative arguments.
	 */
	protected function wpdb_query( $query, $assoc_args = [] ) {
		$this->maybe_load_wpdb( $assoc_args );
		global $wpdb;

		if ( ! isset( $wpdb ) || ! ( $wpdb instanceof wpdb ) ) {
			WP_CLI::error( 'WordPress database (wpdb) is not available. Please install MySQL or MariaDB client tools.' );
		}

		if ( empty( $wpdb->ready ) ) {
			$error = $wpdb->error instanceof \WP_Error ? $wpdb->error->get_error_message() : (string) $wpdb->error;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
			WP_CLI::error( trim( 'Could not connect to the database. ' . strip_tags( (string) $error ) ) );
		}

		$suppress = $wpdb->suppress_errors( true );

		$sql_mode_compat = $this->get_sql_mode_compat_statement( $assoc_args );
		if ( '' !== $sql_mode_compat ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $sql_mode_compat );
		}

		$skip_column_names = Utils\get_flag_value( $assoc_args, 'skip-column-names', false );
		$raw               = Utils\get_flag_value( $assoc_args, 'raw', false );
		$format_value      = static function ( $v ) use ( $raw ) {
			if ( null === $v ) {
				return 'NULL';
			}
			$v = is_scalar( $v ) ? (string) $v : '';
			return $raw ? $v : self::escape_tsv_value( $v );
		};

		foreach ( $this->split_sql_statements( $query ) as $statement ) {
			$statement = trim( $statement );
			if ( '' === $statement ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$result = $wpdb->query( $statement );

			if ( false === $result ) {
				$error = $wpdb->last_error;
				$wpdb->suppress_errors( $suppress );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
				WP_CLI::error( 'Query failed: ' . strip_tags( $error ) );
			}

			// Decide by the leading keyword, so that a SELECT mentioning e.g. 'update' still prints its rows.
			if ( preg_match( '/^(UPDATE|DELETE|INSERT|REPLACE|LOAD\s+DATA)\b/i', $statement ) ) {
				WP_CLI::success( "Query succeeded. Rows affected: {$result}" );
				continue;
			}

			$results = is_array( $wpdb->last_result ) ? $wpdb->last_result : [];
			if ( empty( $results ) ) {
				continue;
			}

			if ( ! $skip_column_names ) {
				WP_CLI::line( implode( "\t", array_map( $format_value, array_keys( get_object_vars( $results[0] ) ) ) ) );
			}

			foreach ( $results as $row ) {
				WP_CLI::line( implode( "\t", array_map( $format_value, array_values( get_object_vars( $row ) ) ) ) );
			}
		}

		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Import SQL content into the database using wpdb.
	 *
	 * Used as a fallback when the mysql/mariadb binary is not available.
	 *
	 * @param string $sql_content SQL content to import.
	 * @param array  $assoc_args  Associative arguments.
	 */
	protected function wpdb_import( $sql_content, $assoc_args = [] ) {
		$this->maybe_load_wpdb( $assoc_args );
		global $wpdb;

		if ( ! isset( $wpdb ) || ! ( $wpdb instanceof wpdb ) ) {
			WP_CLI::error( 'WordPress database (wpdb) is not available. Please install MySQL or MariaDB client tools.' );
		}

		if ( empty( $wpdb->ready ) ) {
			$error = $wpdb->error instanceof \WP_Error ? $wpdb->error->get_error_message() : (string) $wpdb->error;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
			WP_CLI::error( trim( 'Could not connect to the database. ' . strip_tags( (string) $error ) ) );
		}

		$suppress = $wpdb->suppress_errors( true );

		$sql_mode_compat = $this->get_sql_mode_compat_statement( $assoc_args );
		if ( '' !== $sql_mode_compat ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $sql_mode_compat );
		}

		$skip_optimization = Utils\get_flag_value( $assoc_args, 'skip-optimization', false );

		if ( ! $skip_optimization ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET autocommit = 0' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET unique_checks = 0' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET foreign_key_checks = 0' );
		}

		foreach ( $this->split_sql_statements( $sql_content ) as $statement ) {
			$statement = trim( $statement );
			if ( '' === $statement ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$result = $wpdb->query( $statement );
			if ( false === $result ) {
				$error = $wpdb->last_error;

				// Ignore privilege/permission errors for SET statements (e.g. SQL_LOG_BIN, GTID) in dumps when user lacks SUPER admin rights.
				if ( preg_match( '/^(\/\*!\d*\s*)?SET\s/i', $statement ) && ( false !== strpos( $error, 'Access denied' ) || false !== strpos( $error, 'privilege' ) ) ) {
					continue;
				}

				if ( ! $skip_optimization ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$wpdb->query( 'ROLLBACK' );
				}
				$wpdb->suppress_errors( $suppress );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
				WP_CLI::error( 'Import failed: ' . strip_tags( $error ) );
			}
		}

		if ( ! $skip_optimization ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$commit_result = $wpdb->query( 'COMMIT' );
			if ( false === $commit_result ) {
				$error = $wpdb->last_error;
				$wpdb->suppress_errors( $suppress );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
				WP_CLI::error( 'Import failed to commit: ' . strip_tags( $error ) );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET autocommit = 1' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET unique_checks = 1' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'SET foreign_key_checks = 1' );
		}

		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Split a SQL string into individual statements.
	 *
	 * Handles quoted strings and identifiers, comments, and DELIMITER directives,
	 * so that delimiters inside them do not end a statement. Comments are dropped,
	 * except for MySQL conditional comments and optimizer hints.
	 *
	 * Statements are yielded one at a time, so that they don't all have to be
	 * held in memory alongside the SQL string.
	 *
	 * @param string $sql SQL string to split.
	 * @return \Generator<int, string> Individual SQL statements.
	 */
	private function split_sql_statements( $sql ) {
		$current         = '';
		$in_single_quote = false;
		$in_double_quote = false;
		$in_backtick     = false;
		$in_line_comment = false;
		$delimiter       = ';';
		$length          = strlen( $sql );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $sql[ $i ];
			$next = ( $i + 1 < $length ) ? $sql[ $i + 1 ] : '';

			// Check for DELIMITER directive at line boundary / statement start
			if ( ! $in_single_quote && ! $in_double_quote && ! $in_backtick && ! $in_line_comment ) {
				// Compare the keyword first, so the whitespace scan only runs where DELIMITER appears. strspn() also stops at the first non-whitespace byte, unlike trim(), which copies the whole statement.
				if ( 0 === substr_compare( $sql, 'DELIMITER', $i, 9, true ) && strspn( $current, " \t\n\r\0\x0B" ) === strlen( $current ) ) {
					$char_after = ( $i + 9 < $length ) ? $sql[ $i + 9 ] : "\n";
					if ( ' ' === $char_after || "\t" === $char_after || "\r" === $char_after || "\n" === $char_after ) {
						$line_end = strpos( $sql, "\n", $i );
						if ( false === $line_end ) {
							$line_end = $length;
						}
						$delimiter_line = trim( substr( $sql, $i, $line_end - $i ) );
						$new_delimiter  = trim( substr( $delimiter_line, 9 ) );
						if ( '' !== $new_delimiter ) {
							$delimiter = $new_delimiter;
						}
						$current = '';
						$i       = $line_end;
						continue;
					}
				}
			}

			if ( $in_line_comment ) {
				if ( "\n" === $char ) {
					$in_line_comment = false;
					$current        .= $char;
				}
				continue;
			}

			if ( '/' === $char && '*' === $next && ! $in_single_quote && ! $in_double_quote && ! $in_backtick ) {
				$comment_end = strpos( $sql, '*/', $i + 2 );
				$comment_end = false === $comment_end ? $length : $comment_end + 2;
				$marker      = ( $i + 2 < $length ) ? $sql[ $i + 2 ] : '';

				// The server evaluates conditional comments and optimizer hints itself, so they are passed on as is.
				if ( '!' === $marker || '+' === $marker ) {
					$current .= substr( $sql, $i, $comment_end - $i );
				} else {
					$current .= ' ';
				}

				$i = $comment_end - 1;
				continue;
			}

			if ( '-' === $char && '-' === $next && ! $in_single_quote && ! $in_double_quote && ! $in_backtick ) {
				$char_after = ( $i + 2 < $length ) ? $sql[ $i + 2 ] : "\n";
				if ( ' ' === $char_after || "\t" === $char_after || "\r" === $char_after || "\n" === $char_after ) {
					$in_line_comment = true;
					continue;
				}
			}

			if ( '#' === $char && ! $in_single_quote && ! $in_double_quote && ! $in_backtick ) {
				$in_line_comment = true;
				continue;
			}

			// Handle backslash escaping inside quoted strings (e.g. \' or \").
			if ( '\\' === $char && ( $in_single_quote || $in_double_quote ) ) {
				$current .= $char;
				if ( $i + 1 < $length ) {
					$current .= $sql[ ++$i ];
				}
				continue;
			}

			if ( "'" === $char && ! $in_double_quote && ! $in_backtick ) {
				$in_single_quote = ! $in_single_quote;
			} elseif ( '"' === $char && ! $in_single_quote && ! $in_backtick ) {
				$in_double_quote = ! $in_double_quote;
			} elseif ( '`' === $char && ! $in_single_quote && ! $in_double_quote ) {
				$in_backtick = ! $in_backtick;
			}

			$delim_len = strlen( $delimiter );
			if ( ! $in_single_quote && ! $in_double_quote && ! $in_backtick && substr( $sql, $i, $delim_len ) === $delimiter ) {
				$trimmed = trim( $current );
				if ( '' !== $trimmed ) {
					yield $trimmed;
				}
				$current = '';
				$i      += $delim_len - 1;
			} else {
				$current .= $char;
			}
		}

		$trimmed = trim( $current );
		if ( '' !== $trimmed ) {
			yield $trimmed;
		}
	}
}
