<img src="assets/icon.svg" width="64" height="64" alt="">

# BloodPress

WordPress as one native program, written in [Blood](https://blood-lang.org), with PostgreSQL as its database.

BloodPress is a compiler from PHP to Blood, and the parts of PHP that WordPress needs, written in Blood. It converts WordPress and its plugins and themes, then builds them into a single server. No PHP runs. The block editor and the admin screens keep their original JavaScript and CSS, so they are the real ones. Only the PHP behind them is replaced.

It supports the last two major versions of WordPress, 7.1 and 7.2.

**Do not put it on the internet yet.** Blood is pre-alpha, and nobody has audited its TLS and cryptography.

## Build a site

You need:

- Blood 0.0.22 and clang on your `PATH`
- PostgreSQL 18
- free memory for the build: about 13 GB for WordPress alone, 17 GB with WooCommerce

Unpack WordPress from [wordpress.org](https://wordpress.org/download/releases/), put your plugins in `wp-content/plugins` and your themes in `wp-content/themes`, then run:

```sh
tools/build-site.sh path/to/wordpress ./site-server
```

That takes about three minutes. For a faster build of a slower program, add `dev` to the end. Set `MEMORY=20G` to let it use more than 16 GB.

The script lists the PHP functions and classes that your plugins use and BloodPress lacks. Many plugins check for those before they use them, so a list is not always a problem.

Create an empty database, then start the server:

```sh
DB_HOST=127.0.0.1 DB_PORT=5432 DB_USER=wordpress DB_PASSWORD=secret DB_NAME=wordpress \
  ./site-server path/to/wordpress 8080
```

Open `http://localhost:8080` to install WordPress. The server still reads images, scripts and styles from the WordPress folder, and stores uploads there.

These variables change how it runs:

| Variable | Meaning |
| --- | --- |
| `DB_PREFIX` | The start of each table's name. `wp_` by default. |
| `WORKERS` | How many requests it answers at once. 8 by default. |
| `PHP_INI` | PHP settings, such as `upload_max_filesize=8M;memory_limit=512M`. |
| `WP_DEBUG` | Set to `1` for WordPress's debug mode. |
| `SMTP_HOST`, `SMTP_PORT` | The mail server to send through. The port is 587 by default. Without a host, mail is not sent, unless an SMTP plugin does it. |
| `SMTP_USER`, `SMTP_PASSWORD` | The login for the mail server. |
| `SMTP_SECURE` | `tls`, `ssl` or `none`. By default it encrypts when the server offers to. |
| `MAIL_FROM` | The sender's address, if it must differ from the one WordPress uses. |

## Add or update a plugin

Plugins are compiled into the program. To add, update or remove one, change the files in the WordPress folder and build again. You can activate and deactivate plugins in the admin as usual, but installing one there has no effect until the next build.

## What does not work

- `eval()` and `create_function()`. The converter reports each place and the rest of the site still builds.
- Generators run to their end when they are first used. `send()` and endless generators do not work.
- PHP 8.4 property hooks.
- TLS versions before 1.3, for connections to other servers.
- Reading or writing AVIF and HEIC images.
- Backtraces are empty.
- `ALTER TABLE ... ADD ... AFTER` adds the column at the end of the table.
- PHP that recurses without end, or an error inside the runtime, crashes the server. It starts itself again within a second or so, but the requests it was answering are lost.

## How it is checked

The checks compare BloodPress with stock WordPress on PHP and MySQL. They need Docker, and most need Node.

| Command | What it compares |
| --- | --- |
| `tools/test-php.sh` | What the programs in `tests/php` print, on PHP 8.4 and on Blood |
| `tools/replay-sql.sh` | The answers to a list of MySQL queries, on MySQL and on PostgreSQL |
| `tools/compare-pages.mjs` | The HTML of pages, on two running sites |
| `tools/compare-screens.mjs` | Screenshots of the admin in Chromium, and a post written with the block editor |

`tools/reference-site.sh` starts the stock WordPress to compare with. Each script says at the top how to use it.

## Where things are

| Folder | Contents |
| --- | --- |
| `syntax` | The PHP parser |
| `converter` | The compiler from PHP to Blood |
| `runtime` | PHP's types, functions and classes. The classes are PHP files in `runtime/prelude`, which are converted with every site. |
| `mysql` | The translator from MySQL to PostgreSQL |
| `server` | The web server and the database connection |
| `templates` | The files that turn converted code into a program |

---

Created in [T3 Code](https://t3.codes).
