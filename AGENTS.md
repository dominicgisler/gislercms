# AGENTS.md

Notes for AI agents working on GislerCMS. Installation and usage are covered in [README.md](README.md).

## 1. Overview

GislerCMS is a small CMS that runs on ordinary PHP web hosting. Sites install it from a release zip and update themselves from the admin area.

- PHP 8.5 or newer, Slim 3, Twig 3, Laminas components, PDO without an ORM
- MySQL or MariaDB
- Bootstrap 5, jQuery and Sass, without a JS bundler
- Docker for development, GitHub Actions for release packages

## 2. Hard rules

- **Go no further than an open pull request.** Merging, tagging and publishing releases is up to the maintainer. Stop earlier if the request, the change or the maintainer's preferences suggest it, see [Git flow](#8-git-flow).
- **Never submit `/admin/setup` against a database with data.** It drops all `cms__` tables. The setup is open whenever `config/local.php` is missing.
- **Never edit or rename a released migration.** Add a new one.
- **Never commit** `config/local.php`, `config/local.php.bak` or `config/custom.php`. They belong to one installation and can contain credentials. Git ignores them, so do not add them with `git add -f`.
- **Leave `'version' => 'dev-latest'` in `config/default.php` alone.** The release build replaces exactly this string.
- **Keep the PHP version the same everywhere:** `require.php` and `config.platform.php` in `composer.json`, `Dockerfile`, `.github/actions/build/action.yml`, `.github/workflows/tests.yml` and `README.md`. Never raise it as a side effect of another change, see [Release flow](#9-release-flow).

## 3. Commands

| Command | Purpose |
|---|---|
| `make dependencies` | Build the image, run `composer install` |
| `make css` | Compile and minify the SCSS files (needs `vendor/`) |
| `docker compose up -d` | Start the site on http://localhost:8080, MariaDB on port 13306 |
| `make test` | Run all tests, see [Tests](#7-tests) |
| `make update-dependencies` | Run `composer update`; run `make dependencies` afterwards |

For the first start, run the first three commands in this order, then open `/admin/setup`. The database host is `mariadb`; the credentials are in `docker-compose.yml`.

## 4. Code structure

| Path | Content |
|---|---|
| `public/index.php` | Entry point for web and cron |
| `src/Application.php` | Loads the config, registers services and routes |
| `src/Controller/` | Public pages, assets, sitemap, cron |
| `src/Controller/Admin/` | Admin area, one class per page |
| `src/Controller/Module/` | Modules that can be embedded in pages (contact, gallery, ...) |
| `src/Controller/Admin/Module/Manage/` | Admin forms of the modules |
| `src/Model/` | Database models, usually one class per table; almost all SQL lives here |
| `src/Helper/` | Migrations, updater, file system, session |
| `src/Filter/`, `src/Validator/` | Laminas input filters and validators |
| `config/` | `default.php` (settings and routes), `navigation.php` (admin menu) |
| `mysql/` | Numbered migrations |
| `templates/`, `themes/` | Twig templates, themes that override them |
| `translations/` | gettext files for the admin area |
| `public/editor/` | Third-party code: Ace, TinyMCE, file manager |

**Config** is merged in this order, later values win: `config/default.php`, `navigation.php`, `custom.php` (optional), `local.php` (written by the setup), then the `cms__config` table. A value in the table therefore overrides the same setting in every file.

**Routes** come from `settings.classes` in `config/default.php`. Each controller defines `NAME`, `PATTERN` and `METHODS`; the list it is in decides about the login check and caching.

**Templates** are looked up in `themes/<active theme>/`, then `custom_templates/` (optional), then `templates/`.

**Page content** embeds other content with `<pre class="widget">name</pre>` and `<pre class="module">name</pre>`, which `DbModel` replaces when a page is shown.

## 5. How to add ...

**An admin page**
1. Add a controller in `src/Controller/Admin/` that extends `Admin\AbstractController`. Start `PATTERN` with `{admin_route}`; the route is configurable.
2. Add the class to `classes.require_login` in `config/default.php`.
3. Add a template in `templates/admin/` and a menu entry in `config/navigation.php`.

**A module**
1. Add `src/Controller/Module/<Name>ModuleController.php` that extends `AbstractModuleController`, with `$exampleConfig` and `onGet()` / `onPost()`. It is found automatically.
2. For an own admin form, set `$manageController`. The default is a JSON editor.

Sites store the class name in the database, so renaming a module class breaks them.

**A migration**
1. Add `mysql/<next number>_<name>.sql`. Files run in name order, each one once.
2. Start the file with a German description, e.g. `-- Einfügen der Konfiguration für Anzahl Backups`. The admin area shows this line.
3. Keep it to one statement where possible, see [Traps](#10-traps).
4. For a new table, also add it to the `DROP TABLE` list in `001_initial.sql`, before the tables it references. This is the only allowed change to an old migration, because only the setup runs that file.

**A setting**
1. Insert a row into `cms__config` with a migration.
2. Add it to the input filter in `ConfigController` and to `templates/admin/misc/system/config.twig`.
3. Read it with `Config::getConfig('section', 'name')->getValue()`.

**A text in the admin area**
1. Write it in German in the template: `{{ 'Speichern'|trans }}`. The German text is the key.
2. Texts that only exist in PHP, SQL or config files also go into `templates/trans-keys.twig`.
3. Add the entry to both `.po` files, with the English text in `en_US.po`.
4. Compile and commit the `.mo` files, only these are read: `docker compose run --rm --no-deps gislercms msgfmt -o translations/en_US.mo translations/en_US.po`, and the same for `de_DE`.

## 6. Conventions

- Code, comments, commits, issues and PRs are in English. Texts in the admin area and migration descriptions are in German.
- Follow the surrounding code: typed properties, a docblock on every class and method, one controller class per route with `__invoke()`.
- Validate form input with a Laminas `InputFilter`, see `src/Controller/Admin/Redirect/EditController.php`.
- After a successful POST, store a flag in `SessionHelper::getContainer()` and redirect.
- Tables start with `cms__` and have `<name>_id`, `created_at` and `updated_at`.
- Use prepared statements. Column names or sort directions from a request must come from a fixed list, see `DataTablesTrait`.
- Check paths from a request with `FileSystemHelper::joinInside()` or against a list of existing files.

## 7. Tests

PHPUnit 13, without a `phpunit.xml`, and PHPStan with the settings in `phpstan.neon`. `tests.yml` runs everything for every PR and every push to `master`, and also builds the release package. Run the checks yourself before you push, and write in the PR what you did not test.

| What | Command |
|---|---|
| Unit tests | `docker compose run --rm --no-deps gislercms vendor/bin/phpunit --exclude-filter SetupTest tests` |
| One file | `docker compose run --rm --no-deps gislercms vendor/bin/phpunit tests/UpdateHelperTest.php` |
| Everything, including the browser test | `make test` |
| Static analysis | `docker compose run --rm --no-deps gislercms vendor/bin/phpstan analyse --memory-limit=1G` |

- `SetupTest` runs setup, home page, login and dashboard in headless Chrome. The tests build on each other, and the last one closes the browser. It needs the hosts `gislercms` and `mariadb-test`, so it only works inside Docker.
- `make test` restarts the containers and moves `config/local.php` away while it runs. Your development database is not used.
- A passing run reports one deprecation, it comes from an empty-zip test.
- **Controllers cannot be created in a unit test.** Their constructor calls `exit` on the command line, which ends PHPUnit. Put logic into a helper or a public static method and test that, like `BackupController::getBackups()`.
- PHPUnit ignores `@dataProvider` and `@depends` comments. Use the attributes `#[DataProvider]` and `#[Depends]`.
- Name test files `*Test.php`; base classes need another name, like `AbstractTestCase.php`.

## 8. Git flow

- How far to go depends on the request. A question or a review changes nothing, a small edit can stay uncommitted, and a finished change on its own topic can become a PR. Follow what the maintainer asked for or prefers; if it is unclear, stop before the next step and ask.
- `master` is the only long-lived branch. It only accepts PRs, merged by squash or rebase (linear history, no force push).
- Branch from the current `master`, one topic per branch.
- Commit messages follow [Conventional Commits](https://www.conventionalcommits.org): `fix: parse backup file names with any version string`. Use `feat`, `fix`, `docs`, `test`, `refactor`, `build`, `ci` or `chore`, and explain the reason in the body if it is not obvious. Older commits do not follow this yet.
- Use the same format for the PR title. It becomes the commit message of a squash merge and a line in the release notes.
- Describe in the PR: summary, behavior changes, tests, and what was not tested. Link issues with `Fixes #123`.
- New issues use the templates in `.github/ISSUE_TEMPLATE`. Search the open issues first, many known weaknesses are already listed there.

## 9. Release flow

1. **Every merge to `master` is published.** `dev-latest.yml` replaces the `dev-latest` pre-release, which sites can install from their update page.
2. For a version, the maintainer publishes a GitHub release with a new tag like `v1.2.3` on `master`.
3. `release.yml` builds `gislercms.zip` from that tag, writes the version into it, checks the package and attaches it. This takes about a minute; sites can install the update once the zip is there.

- `build.sh` only packages the folders it lists. Add a new top-level folder there, and in `UpdateHelper::install()` if an update has to remove its old files.
- An update replaces `src`, `templates`, `translations`, `mysql`, `vendor` and most of `public` completely. Changes to a site belong in `config/custom.php`, `custom_templates/` or a theme.
- The updater does not check the PHP version. If a release needs a newer PHP than a site has, the update breaks that site until its PHP version is raised. Mention a higher PHP version clearly in the PR and the release notes.
- An update is installed by the updater of the version that is already on the site. Changes to `UpdateHelper` only take effect one release later.

## 10. Traps

**Routing and config**
- `PageController` matches every path and must stay last in `classes.default_nocache`. A fixed route behind it stops the whole site with a `BadRouteException`.
- Lists are appended when config files are merged, not replaced. A controller added in `config/custom.php` therefore belongs in `classes.default` or `classes.require_login`, never in `default_nocache`.
- A controller that is not registered causes no error, its URL just shows the 404 page.

**Models and database**
- Models never return `null` for a missing row, but an empty object with ID 0. Check `$page->getPageId() > 0`.
- `save()` returns the stored object and does not update the one you called it on. Use the return value to get the new ID.
- If a statement in a migration fails, the statements before it stay applied, but the migration is not marked as done. The next run starts with the first statement again.

**Templates, CSS and JS**
- The setup turns on the Twig cache. If a template change does not show up, run `rm -rf cache/*`.
- Everything in `public/css` except the `.scss` files is generated, and so are the libraries in `public/js`. Only edit `admin.js`, `script.js` and `dataTables/*.json` there.
- Sass is pinned to version 1 in the `Dockerfile` and the build action. Sass 2 cannot compile the Bootstrap 5 files.
- Chart.js comes from npm through the `repositories` entry in `composer.json`, because its Composer package has no built files. To update it, change version, URL and checksum there. Dependabot does not do this.
- `composer update` does not copy the JS libraries to `public/js`, only `composer install` does.
- Do not edit `public/editor/`. If you update the file manager, keep the login check at the top of `public/editor/filemanager/config/config.php`: it runs outside of Slim, so nothing else protects it.

**Development setup**
- If a script fails with `env: 'bash\r'`, Git checked it out with Windows line endings (`core.autocrlf=true`). Convert it with `sed -i 's/\r$//' build.sh build_css.sh`. `git status` then lists both files, but there is nothing to commit; `git add` clears the entries.
- Containers write files as root, e.g. `vendor/`, `drivers/` and compiled `.mo` files.
- Alpine-based PHP images do not work, they lack `GLOB_BRACE`.
- If `make test` is interrupted, your config is still in `config/local.php.bak`. Move it back.
- `build.sh` packages the whole working copy, including untracked themes, uploads and `config/custom.php`. Release packages therefore only come from GitHub Actions; use a clean clone to test the script.
- Cron runs through the same entry point: `php public/index.php /cron POST`. It also creates backups.
