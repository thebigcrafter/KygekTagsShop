# KygekTagsShop

[![Build](https://github.com/thebigcrafter/KygekTagsShop/actions/workflows/build.yml/badge.svg?branch=main)](https://github.com/thebigcrafter/KygekTagsShop/actions/workflows/build.yml)
[![Latest release](https://img.shields.io/github/v/release/thebigcrafter/KygekTagsShop)](https://github.com/thebigcrafter/KygekTagsShop/releases)
[![Downloads](https://img.shields.io/github/downloads/thebigcrafter/KygekTagsShop/total)](https://github.com/thebigcrafter/KygekTagsShop/releases)
[![License](https://img.shields.io/github/license/thebigcrafter/KygekTagsShop)](LICENSE)
[![Discord](https://img.shields.io/discord/1087729577004122112?label=Discord&color=5865F2&logo=discord)](https://discord.gg/PykBfE2TZ9)

> [!IMPORTANT]
> Since version `1.1.5`, thebigcrafter's KygekTagsShop plugin is tailored mainly to work with the [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) server software. Plugin support on other post-PMMP forks are not guaranteed nor endorsed by thebigcrafter; if you would like to expand support into other post-PMMP forks, consider forking the [*`PM5-PMMP`*](https://github.com/thebigcrafter/KygekTagsShop/tree/pm5-pmmp) branch (which will bring you back to the original PMMP 5 version) into a new repository.

## Requirements

- PHP 8.4.
- Axolotl-PM API 5.0.0 minimum, with compatibility checked through PocketMine-MP release 5.52.0.
- SimpleEconomy is optional and can be disabled with `enable-economy`. When disabled or unavailable, tags are free.
- PurePerms is optional. When it is available, tag permissions are managed through it.

KygekTagsShop is an Axolotl-PM plugin that lets players buy, sell and display configurable name tags through forms.

## Features

- Buy and sell tags through an in-game form interface.
- Own multiple tags and choose an active tag from the Tag Locker.
- Choose visual tags or redeemable name-tag vouchers with the `tag-type` setting.
- Configure tag prices, required permissions and display-name formatting.
- Enable or disable buying and selling independently in the configuration.
- Support optional SimpleEconomy balances through [EconomyProviderAPI](https://github.com/AxolotlBucketLabs/EconomyProviderAPI) and PurePerms tag permissions.
- Store tag ownership in SQLite or MySQL through libasynql.
- Customize messages, language, command aliases and form text.
- Provide an API and `TagBuyEvent`/`TagSellEvent` events for addons.
- Support the following bundled languages: English, Indonesian, Spanish, Romanian, French, German, Turkish, Vietnamese and Russian.

## Installation

1. Download a release from [GitHub Releases](https://github.com/thebigcrafter/KygekTagsShop/releases) or a verified development artifact.
2. Copy `KygekTagsShop.phar` into the server's `plugins` directory.
3. Start or restart Axolotl-PM.
4. Edit `plugin_data/KygekTagsShop/config.yml` when you need to change tags, forms, language or storage.

Development builds may contain unfinished changes and should be tested on a staging server before being used on a production server.

## Commands and permissions

| Command | Permission | Description |
| --- | --- | --- |
| `/tagsshop` | `kygektagsshop.tags` | Open the tag shop. |
| `/tag <tag-id-or-name> <player> [item|visual]` | `kygektagsshop.give` | Give a voucher or grant and activate a tag. |
| `/tagsshop give <tag-id-or-name> <player> [item|visual]` | `kygektagsshop.give` | Namespaced alternative for the give command. |

The shop command is player-only. The give command can be run by an operator or the console. Its tag argument can be a zero-based tag ID or a visible tag name. If the optional type is omitted, the command uses the configured `tag-type`. A voucher is a tradeable name tag. Right-click it on a block, in the air or on an entity to claim it. The `/tagsshop give` form remains available if another plugin takes the `/tag` alias. The shop command description and additional aliases can be changed with `command-desc` and `command-aliases` in `config.yml`.

## Configuration

The generated `config.yml` controls:

- Language, message prefix and form text.
- Command description and aliases.
- Whether the plugin returns to a previous form after closing one.
- The tag list, prices, required permissions, independent buy and sell switches, and player display-name format.
- `enable-economy`, which controls SimpleEconomy integration independently from buying and selling.
- `tag-type`, which is `VISUAL` by default or `ITEM` to issue claimable name-tag vouchers for shop purchases.
- SQLite or MySQL connection settings and the asynchronous query worker limit.

The default database is SQLite. Configure the `database.mysql` section only when `database.type` is set to `mysql`. Keep database credentials outside public repositories and avoid using a root database account.

## Developer API

Addons can access the API through `Kygekraqmak\KygekTagsShop\TagsShop::getAPI()`.

Tag IDs are zero-based and follow the order of the configured `tags` list. `getPlayerTag()` returns the active tag ID, while `getPlayerTags()` returns every owned tag ID. Use `selectPlayerTag()` to activate an owned tag without charging the player. Crate and reward plugins can grant tags without using the shop with `grantPlayerTag()`:

```php
\Kygekraqmak\KygekTagsShop\TagsShop::getAPI()->grantPlayerTag($player, $tagId, activate: true);
```

Pass `false` for `activate` to add the tag to the player's locker without changing their active tag.

Crate and reward plugins can create an item-mode reward with `giveTagVoucher()`:

```php
\Kygekraqmak\KygekTagsShop\TagsShop::getAPI()->giveTagVoucher($player, $tagId);
```

`getDataLocation()` returns the configured SQLite database path, resolved relative to the plugin data folder when necessary. It returns an empty string when the configured backend does not use a local SQLite file.

The plugin dispatches:

- `Kygekraqmak\KygekTagsShop\event\TagBuyEvent` after a tag purchase.
- `Kygekraqmak\KygekTagsShop\event\TagSellEvent` after a tag sale.

Check the source and event classes in this repository for the current method and event contracts.

## Development

Install the locked development dependencies and run the static analysis command:

```shell
composer install --no-interaction
composer analyse
```

The GitHub Actions workflow builds and uploads the plugin PHAR with the repository's pinned build action. A successful packaging run does not replace runtime, client or gameplay testing on a staging server.

## Contributing

Contributions and translations are welcome. For a new translation, copy `resources/lang/en.yml`, use the appropriate language code and open a [pull request](https://github.com/thebigcrafter/KygekTagsShop/pulls).

## License

KygekTagsShop is licensed under the [GNU General Public License v3.0](https://github.com/thebigcrafter/KygekTagsShop/blob/main/LICENSE).
