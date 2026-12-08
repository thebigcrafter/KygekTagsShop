<?php

/*
 *  PLUGIN BY:
 *   _    __                  _                                     _
 *  | |  / /                 | |                                   | |
 *  | | / /                  | |                                   | |
 *  | |/ / _   _  ____   ____| | ______ ____   _____ ______   ____ | | __
 *  | |\ \| | | |/ __ \ / __ \ |/ /  __/ __ \ / __  | _  _ \ / __ \| |/ /
 *  | | \ \ \_| | <__> |  ___/   <| / | <__> | <__| | |\ |\ | <__> |   <
 *  |_|  \_\__  |\___  |\____|_|\_\_|  \____^_\___  |_||_||_|\____^_\|\_\
 *            | |    | |                          | |
 *         ___/ | ___/ |                          | |
 *        |____/ |____/                           |_|
 *
 * A PocketMine-MP plugin that allows players to use tags
 * Copyright (C) 2020-2023 Kygekraqmak
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace Kygekraqmak\KygekTagsShop;

use Closure;
use Kygekraqmak\KygekTagsShop\event\TagBuyEvent;
use Kygekraqmak\KygekTagsShop\event\TagSellEvent;
use AxolotlBucketLabs\EconomyProviderAPI\EconomyProvider;
use pocketmine\item\Item;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use poggit\libasynql\DataConnector;
use function array_keys;
use function array_values;
use function explode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function preg_match;
use function str_replace;
use function str_starts_with;
use function strtolower;

/**
 * KygekTagsShop API class
 *
 * @package Kygekraqmak\KygekTagsShop
 */
class TagsActions {
	public const API_VERSION = 1.4;
	private const VOUCHER_NBT_KEY = "kygektagsshop_voucher";

	/** @var TagsShop */
	private $plugin;

	/** @var array<string, mixed> */
	private array $config;
	/** @var DataConnector */
	private $data;

	/** @var bool */
	private $economyEnabled;

	private ?EconomyProvider $economyProvider;

	/** @var bool */
	private $purePermsEnabled;

	/** @var array<string, true> */
	private array $pendingTransactions = [];

	/** @param array<string, mixed> $config */
	public function __construct(
		TagsShop $plugin,
		array $config,
		DataConnector $data,
		bool $economyEnabled,
		bool $purePermsEnabled,
		?EconomyProvider $economyProvider = null,
	) {
		$this->plugin = $plugin;
		$this->config = $config;
		$this->data = $data;
		$this->economyEnabled = $economyEnabled;
		$this->economyProvider = $economyProvider;
		$this->purePermsEnabled = $purePermsEnabled;
	}

	private function getEconomyProvider() : EconomyProvider {
		if ($this->economyProvider === null) {
			throw new \LogicException("The economy provider is not available");
		}
		return $this->economyProvider;
	}

	/**
	 * Get tags in config file
	 *
	 * Returns an multidimensional associative array (ID => [tag => [price, [permissions]]) or null if there are no tags
	 * ID always starts from 0 and is ordered as that of in config file
	 */
	/** @return array<int, array<string, array{0: string, 1: string}>>|null */
	public function getAllTags() : ?array {
		$alltags = [];
		$rawTags = $this->config["tags"] ?? null;
		if (!is_array($rawTags) || $rawTags === []) {
			return null;
		}

		foreach ($rawTags as $rawTag) {
			if (!is_string($rawTag)) {
				continue;
			}
			$parts = explode(":", $rawTag, 3);
			if (count($parts) !== 3) {
				continue;
			}
			$alltags[][str_replace("&", "§", $parts[0] . "&r")] = [
				$parts[1],
				$parts[2],
			];
		}

		return $alltags;
	}

	/**
	 * Get price of a tag
	 *
	 * Returns null if:
	 * - SimpleEconomy plugin is not installed or enabled, and/or
	 * - tag ID doesn't exists
	 */
	public function getTagPrice(int $tagid) : ?int {
		$tag = $this->getTagData($tagid);
		if (!$this->economyEnabled || $tag === null) {
			return null;
		}
		return (int) $tag[0];
	}

	/**
	 * Get permissions of a tag
	 *
	 * Returns null if:
	 * - PurePerms plugin is not installed or enabled, and/or
	 * - tag ID doesn't exists
	 */
	/** @return list<string>|null */
	public function getTagPermissions(int $tagid) : ?array {
		$tag = $this->getTagData($tagid);
		if (!$this->purePermsEnabled || $tag === null) {
			return null;
		}

		$permissions = $tag[1];
		$permissions = str_replace(
			["[", "]", ",", "'", "\""],
			"",
			$permissions,
		);
		$permissions = explode(" ", $permissions);
		return (array) $permissions;
	}

	/**
	 * Get tag display
	 *
	 * Returns null if tag ID doesn't exists
	 */
	public function getTagName(int $tagid) : ?string {
		$tags = $this->getAllTags();
		if ($tags === null || !isset($tags[$tagid])) {
			return null;
		}
		$name = array_key_first($tags[$tagid]);
		return is_string($name) ? $name : null;
	}

	/**
	 * Checks if tag exists in config
	 */
	public function tagExists(int $tagid) : bool {
		return isset($this->getAllTags()[$tagid]);
	}

	/**
	 * Gets player's tag ID from database
	 *
	 * Returns null if player doesn't have tag
	 */
	public function getPlayerTag(Player $player, Closure $callback, ?Closure $onError = null) : void {
		$this->getData($player, $callback, $onError);
	}

	/**
	 * Gets all tag IDs owned by a player.
	 *
	 * @param Closure(list<int>): void $callback
	 */
	public function getPlayerTags(Player $player, Closure $callback, ?Closure $onError = null) : void {
		$this->data->executeSelect(
			"kygektagsshop.get_owned",
			["player" => strtolower($player->getName())],
			static function (array $rows) use ($callback) : void {
				$tagIds = [];
				foreach ($rows as $row) {
					$tagId = is_array($row) ? ($row["tagid"] ?? null) : null;
					if (is_numeric($tagId) && !in_array((int) $tagId, $tagIds, true)) {
						$tagIds[] = (int) $tagId;
					}
				}
				$callback($tagIds);
			},
			$onError,
		);
	}

	/**
	 * Returns the configured tag delivery type, defaulting to visual tags for older configs.
	 */
	public function getTagType() : string {
		$type = $this->config["tag-type"] ?? null;
		return is_string($type) && strtolower($type) === "item" ? "ITEM" : "VISUAL";
	}

	/**
	 * Finds a configured tag by ID or by its visible name, ignoring Minecraft formatting codes.
	 */
	public function findTagId(string $identifier) : ?int {
		$tags = $this->getAllTags();
		if ($tags === null) {
			return null;
		}
		if (ctype_digit($identifier)) {
			$tagId = (int) $identifier;
			return isset($tags[$tagId]) ? $tagId : null;
		}

		$needle = strtolower(trim(TextFormat::clean(str_replace("&", "§", $identifier))));
		foreach ($tags as $tagId => $tag) {
			$name = array_key_first($tag);
			if (is_string($name) && strtolower(trim(TextFormat::clean($name))) === $needle) {
				return $tagId;
			}
		}
		return null;
	}

	/**
	 * Creates an item voucher for the given configured tag.
	 */
	public function createTagVoucher(int $tagid) : ?Item {
		$tagName = $this->getTagName($tagid);
		if ($tagName === null) {
			return null;
		}

		$item = VanillaItems::NAME_TAG();
		$item->setCustomName($tagName . TextFormat::RESET . TextFormat::GRAY . " (Tag Voucher)");
		$voucherTag = $item->getNamedTag()->getCompoundTag(self::VOUCHER_NBT_KEY);
		if ($voucherTag === null) {
			$voucherTag = new \pocketmine\nbt\tag\CompoundTag();
		}
		$voucherTag->setInt("tagid", $tagid);
		$voucherTag->setString("tagname", $tagName);
		$item->getNamedTag()->setTag(self::VOUCHER_NBT_KEY, $voucherTag);
		return $item;
	}

	/**
	 * Checks whether an item carries a KygekTagsShop voucher marker.
	 */
	public function isTagVoucher(Item $item) : bool {
		return $item->getTypeId() === ItemTypeIds::NAME_TAG &&
			$item->getNamedTag()->getCompoundTag(self::VOUCHER_NBT_KEY) !== null;
	}

	/**
	 * Gives a player a voucher without charging money. Intended for crates and reward integrations.
	 *
	 * @param Closure(): void|null $onSuccess
	 * @param Closure(): void|null $onError
	 */
	public function giveTagVoucher(
		Player $player,
		int $tagid,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		$item = $this->createTagVoucher($tagid);
		if ($item === null || !$player->getInventory()->canAddItem($item)) {
			$onError?->__invoke();
			return;
		}
		if ($player->getInventory()->addItem($item) !== []) {
			$onError?->__invoke();
			return;
		}
		$onSuccess?->__invoke();
	}

	/**
	 * Redeems one voucher held by the player and activates its configured tag.
	 */
	public function claimTagVoucher(Player $player, Item $usedItem) : void {
		if (!$this->isTagVoucher($usedItem)) {
			return;
		}
		$usedTag = $this->resolveVoucherTagId($usedItem);
		if ($usedTag === null) {
			$player->sendMessage($this->plugin->messages["kygektagsshop.warning.invalidtagvoucher"]);
			return;
		}

		$inventory = $player->getInventory();
		$heldItem = $inventory->getItemInHand();
		if (!$this->isTagVoucher($heldItem) || $this->resolveVoucherTagId($heldItem) !== $usedTag) {
			return;
		}

		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;
		$voucher = clone $heldItem;
		$voucher->setCount(1);
		if ($heldItem->getCount() === 1) {
			$inventory->setItemInHand(VanillaItems::AIR());
		} else {
			$heldItem->setCount($heldItem->getCount() - 1);
			$inventory->setItemInHand($heldItem);
		}

		$this->getPlayerTags($player, function (array $tagIds) use (
			$player,
			$voucher,
			$usedTag,
			$transactionKey,
		) : void {
			if (in_array($usedTag, $tagIds, true)) {
				$this->restoreVoucher($player, $voucher);
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage($this->plugin->messages["kygektagsshop.warning.playeralreadyowns"]);
				return;
			}

			$this->setData($player, $usedTag, function () use ($player, $usedTag, $transactionKey) : void {
				unset($this->pendingTransactions[$transactionKey]);
				$this->setUperm($player, $usedTag);
				$this->applyTagDisplayName($player, $usedTag);
				$tagName = $this->getTagName($usedTag) ?? "";
				$player->sendMessage(str_replace("{tag}", TextFormat::clean($tagName), $this->plugin->messages["kygektagsshop.info.tagvoucherclaimed"]));
			}, function () use ($player, $usedTag, $voucher, $transactionKey) : void {
				$this->data->executeChange(
					"kygektagsshop.remove_owned",
					["player" => strtolower($player->getName()), "tagid" => $usedTag],
					function () use ($player, $voucher, $transactionKey) : void {
						$this->restoreVoucher($player, $voucher);
						unset($this->pendingTransactions[$transactionKey]);
						$player->sendMessage($this->plugin->messages["kygektagsshop.warning.transactionfailed"]);
					},
					function () use ($player, $voucher, $transactionKey) : void {
						$this->plugin->getLogger()->warning("KygekTagsShop could not roll back a failed tag voucher claim.");
						$this->restoreVoucher($player, $voucher);
						unset($this->pendingTransactions[$transactionKey]);
						$player->sendMessage($this->plugin->messages["kygektagsshop.warning.transactionfailed"]);
					},
				);
			});
		}, function () use ($player, $voucher, $transactionKey) : void {
			$this->restoreVoucher($player, $voucher);
			unset($this->pendingTransactions[$transactionKey]);
			$player->sendMessage($this->plugin->messages["kygektagsshop.warning.transactionfailed"]);
		});
	}

	private function resolveVoucherTagId(Item $item) : ?int {
		$voucher = $item->getNamedTag()->getCompoundTag(self::VOUCHER_NBT_KEY);
		if ($voucher === null) {
			return null;
		}

		$tagName = $voucher->getString("tagname", "");
		$tagId = $voucher->getInt("tagid", -1);
		if ($this->getTagName($tagId) === $tagName) {
			return $tagId;
		}

		$tags = $this->getAllTags();
		if ($tags === null) {
			return null;
		}
		foreach ($tags as $currentId => $tag) {
			if (array_key_first($tag) === $tagName) {
				return $currentId;
			}
		}
		return null;
	}

	private function restoreVoucher(Player $player, Item $voucher) : void {
		if ($player->isConnected() && $player->getInventory()->canAddItem($voucher)) {
			$leftovers = $player->getInventory()->addItem($voucher);
			if ($leftovers === []) {
				return;
			}
			$voucher = $leftovers[0];
		}
		$player->getWorld()->dropItem($player->getPosition(), $voucher);
	}

	/**
	 * Grants a tag without charging money. This is intended for integrations such as crate plugins.
	 *
	 * @param Closure(): void|null $onSuccess
	 * @param Closure(): void|null $onError
	 */
	public function grantPlayerTag(
		Player $player,
		int $tagid,
		bool $activate = true,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		if (!$this->tagExists($tagid)) {
			$onError?->__invoke();
			return;
		}
		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			$onError?->__invoke();
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;

		$success = function () use ($player, $tagid, $activate, $onSuccess, $transactionKey) : void {
			unset($this->pendingTransactions[$transactionKey]);
			$this->setUperm($player, $tagid);
			if ($activate) {
																	$this->applyTagDisplayName($player, $tagid);
			}
			$onSuccess?->__invoke();
		};
		$error = function () use ($transactionKey, $onError) : void {
			unset($this->pendingTransactions[$transactionKey]);
			$onError?->__invoke();
		};

		if ($activate) {
			$this->setData($player, $tagid, $success, $error);
			return;
		}

		$this->data->executeChange(
			"kygektagsshop.add_owned",
			[
				"player" => strtolower($player->getName()),
				"tagid" => $tagid,
			],
			static function () use ($success) : void {
				$success();
			},
			$error,
		);
	}

	/**
	 * Activates a tag the player already owns without charging them.
	 *
	 * @param Closure(): void|null $onSuccess
	 * @param Closure(): void|null $onError
	 */
	public function selectPlayerTag(
		Player $player,
		int $tagid,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		if (!$this->tagExists($tagid)) {
			$onError?->__invoke();
			return;
		}
		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			$onError?->__invoke();
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;

		$this->getPlayerTags($player, function (array $tagIds) use (
			$player,
			$tagid,
			$onSuccess,
			$onError,
			$transactionKey,
		) : void {
			if (!in_array($tagid, $tagIds, true)) {
				unset($this->pendingTransactions[$transactionKey]);
				$onError?->__invoke();
				return;
			}

			$this->setActiveData(
				$player,
				$tagid,
				function () use ($player, $tagid, $onSuccess, $transactionKey) : void {
					unset($this->pendingTransactions[$transactionKey]);
									$this->applyTagDisplayName($player, $tagid);
					$onSuccess?->__invoke();
				},
				function () use ($transactionKey, $onError) : void {
					unset($this->pendingTransactions[$transactionKey]);
					$onError?->__invoke();
				},
			);
		}, function () use ($transactionKey, $onError) : void {
			unset($this->pendingTransactions[$transactionKey]);
			$onError?->__invoke();
		});
	}

	/**
	 * Clears the active tag while keeping the player's owned tags.
	 *
	 * @param Closure(): void|null $onSuccess
	 * @param Closure(): void|null $onError
	 */
	public function clearActiveTag(
		Player $player,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			$onError?->__invoke();
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;
		$this->setActiveData(
			$player,
			-1,
			function () use ($player, $onSuccess, $transactionKey) : void {
				unset($this->pendingTransactions[$transactionKey]);
				$player->setDisplayName($player->getName());
				$onSuccess?->__invoke();
			},
			function () use ($transactionKey, $onError) : void {
				unset($this->pendingTransactions[$transactionKey]);
				$onError?->__invoke();
			},
		);
	}

	public function unSetUperm(Player $player, int $tagid) : void {
		$permissions = $this->getTagPermissions($tagid);
		if ($permissions === null) {
			return;
		}
		foreach ($permissions as $permission) {
			TagsShop::getInstance()
				->getPurePerms()
				->getUserDataMgr()
				->unsetPermission($player, $permission);
		}
	}

	/**
	 * Removes tag from player
	 *
	 * Sends a warning message if player doesn't have a tag
	 */
	public function unsetPlayerTag(Player $player) : void {
		if (($this->config["enable-selling"] ?? true) !== true) {
			$player->sendMessage(
				$this->plugin->messages["kygektagsshop.warning.sellingdisabled"],
			);
			return;
		}
		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;
		$this->getPlayerTag($player, function (int $tagid) use (
			$player,
			$transactionKey,
		) : void {
			if ($tagid == -1) {
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage(
					$this->plugin->messages["kygektagsshop.warning.playerhasnotag"],
				);
				return;
			}
			if ($this->economyEnabled) {
				$tagprice = $this->getTagPrice($tagid);
				if ($tagprice === null) {
					unset($this->pendingTransactions[$transactionKey]);
					return;
				}
				$this->getEconomyProvider()->addMoney(
					$player,
					$tagprice,
					function (bool $updated) use ($player, $tagid, $tagprice, $transactionKey) : void {
						if (!$updated) {
							unset($this->pendingTransactions[$transactionKey]);
							$player->sendMessage(
								$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
									"The transaction failed; your tag was not changed.",
							);
							return;
						}
						$this->completeTagSale($player, $tagid, $tagprice, $transactionKey, true);
					},
				);
				return;
			}

			$this->completeTagSale($player, $tagid, 0, $transactionKey, false);
		}, function () use ($player, $transactionKey) : void {
			unset($this->pendingTransactions[$transactionKey]);
			$player->sendMessage(
				$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
					"The transaction failed; your tag was not changed.",
			);
		});
	}

	private function completeTagSale(
		Player $player,
		int $tagid,
		int $tagprice,
		string $transactionKey,
		bool $paid,
	) : void {
		$this->removeOwnedTag(
			$player,
			$tagid,
			function () use ($player, $tagid, $tagprice, $transactionKey, $paid) : void {
				unset($this->pendingTransactions[$transactionKey]);
				(new TagSellEvent($player, $tagid))->call();
				$this->removeTagPermissionsNotOwned($player, $tagid);
				$message = $paid
					? str_replace(
						"{price}",
						"$" . $tagprice,
						$this->plugin->messages["kygektagsshop.info.economyselltagsuccess"],
					)
					: $this->plugin->messages["kygektagsshop.info.freeselltagsuccess"];
				$player->sendMessage($message);
			},
			function () use ($player, $tagprice, $transactionKey, $paid) : void {
				if (!$paid) {
					unset($this->pendingTransactions[$transactionKey]);
					$player->sendMessage(
						$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
							"The transaction failed; your tag was not changed.",
					);
					return;
				}

				$this->getEconomyProvider()->takeMoney(
					$player,
					$tagprice,
					function (bool $refunded) use ($player, $transactionKey) : void {
						unset($this->pendingTransactions[$transactionKey]);
						if (!$refunded) {
							$this->plugin->getLogger()->warning("KygekTagsShop could not reverse a failed tag sale.");
						}
						$player->sendMessage(
							$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
								"The transaction failed; your tag was not changed.",
						);
					},
				);
			},
		);
	}

	private function removeTagPermissionsNotOwned(Player $player, int $removedTagId) : void {
		if (!$this->purePermsEnabled) {
			return;
		}

		$removedPermissions = $this->getTagPermissions($removedTagId) ?? [];
		$this->getPlayerTags($player, function (array $tagIds) use ($player, $removedPermissions) : void {
			$ownedPermissions = [];
			foreach ($tagIds as $tagid) {
				foreach ($this->getTagPermissions($tagid) ?? [] as $permission) {
					$ownedPermissions[$permission] = true;
				}
			}

			foreach ($removedPermissions as $permission) {
				if ($permission !== "" && !isset($ownedPermissions[$permission])) {
					TagsShop::getInstance()
						->getPurePerms()
						->getUserDataMgr()
						->unsetPermission($player, $permission);
				}
			}
		});
	}

	public function setUperm(Player $player, int $tagid) : void {
		$permissions = $this->getTagPermissions($tagid);
		if ($permissions === null) {
			return;
		}
		foreach ($permissions as $permission) {
			if ($permission == "") {
				break;
			}
			TagsShop::getInstance()
				->getPurePerms()
				->getUserDataMgr()
				->setPermission($player, $permission);
		}
	}

	private function canReceiveVoucher(Player $player, int $tagid) : bool {
		$voucher = $this->createTagVoucher($tagid);
		return $voucher !== null && $player->getInventory()->canAddItem($voucher);
	}

	private function completeItemPurchase(Player $player, int $tagid, string $transactionKey, ?int $price) : void {
		$this->giveTagVoucher($player, $tagid, function () use ($player, $tagid, $transactionKey, $price) : void {
			unset($this->pendingTransactions[$transactionKey]);
			(new TagBuyEvent($player, $tagid))->call();
			$message = $price === null
				? $this->plugin->messages["kygektagsshop.info.freebuyvouchersuccess"]
				: str_replace(
					"{price}",
					"$" . $price,
					$this->plugin->messages["kygektagsshop.info.economybuyvouchersuccess"],
				);
			$player->sendMessage($message);
		}, function () use ($player, $price, $transactionKey) : void {
			if ($price === null) {
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage($this->plugin->messages["kygektagsshop.warning.inventoryfull"]);
				return;
			}
			$this->getEconomyProvider()->addMoney(
				$player,
				$price,
				function (bool $refunded) use ($player, $transactionKey) : void {
					unset($this->pendingTransactions[$transactionKey]);
					if (!$refunded) {
						$this->plugin->getLogger()->warning("KygekTagsShop could not refund a failed tag voucher purchase.");
					}
					$player->sendMessage($this->plugin->messages["kygektagsshop.warning.inventoryfull"]);
				},
			);
		});
	}

	/**
	 * Sets a tag to player
	 *
	 * Sends a warning message if player have a tag or player doesn't have enough money
	 */
	public function setPlayerTag(Player $player, int $tagid) : void {
		if (($this->config["enable-buying"] ?? true) !== true) {
			$player->sendMessage(
				$this->plugin->messages["kygektagsshop.warning.buyingdisabled"],
			);
			return;
		}
		if (!$this->tagExists($tagid)) {
			return;
		}
		$transactionKey = strtolower($player->getName());
		if (isset($this->pendingTransactions[$transactionKey])) {
			return;
		}
		$this->pendingTransactions[$transactionKey] = true;
		$this->getPlayerTags($player, function (array $tagIds) use (
			$player,
			$tagid,
			$transactionKey,
		) : void {
			if (in_array($tagid, $tagIds, true)) {
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage(
					$this->plugin->messages["kygektagsshop.warning.playerhastag"],
				);
				return;
			}
			if ($this->getTagType() === "ITEM" && !$this->canReceiveVoucher($player, $tagid)) {
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage($this->plugin->messages["kygektagsshop.warning.inventoryfull"]);
				return;
			}
			if ($this->economyEnabled) {
				$this->getEconomyProvider()->getMoney(
					$player,
					function (float|int $balance) use (
						$tagid,
						$player,
						$transactionKey,
					) : void {
						$tagprice = $this->getTagPrice($tagid);
						$balance = (int) floor($balance);
						if ($tagprice === null) {
							unset($this->pendingTransactions[$transactionKey]);
							return;
						}
						$money = "$" . ($tagprice - $balance);

						if ($balance < $tagprice) {
							$player->sendMessage(
								str_replace(
									"{price}",
									$money,
									$this->plugin->messages["kygektagsshop.warning.notenoughmoney"],
								),
							);
							unset($this->pendingTransactions[$transactionKey]);
							return;
						}

						$this->getEconomyProvider()->takeMoney(
							$player,
							$tagprice,
							function (bool $updated) use ($player, $tagid, $tagprice, $transactionKey) : void {
								if (!$updated) {
									unset($this->pendingTransactions[$transactionKey]);
									$player->sendMessage(
										$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
											"The transaction failed; your tag was not changed.",
									);
									return;
								}
							if ($this->getTagType() === "ITEM") {
								$this->completeItemPurchase($player, $tagid, $transactionKey, $tagprice);
								return;
							}

								$this->setData($player, $tagid, function () use ($player, $tagid, $tagprice, $transactionKey) : void {
									unset($this->pendingTransactions[$transactionKey]);
									(new TagBuyEvent($player, $tagid))->call();
									$this->applyTagDisplayName($player, $tagid);
									if ($this->purePermsEnabled) {
										$this->setUperm($player, $tagid);
									}
									$player->sendMessage(
										str_replace(
											"{price}",
											"$" . $tagprice,
											$this->plugin->messages["kygektagsshop.info.economybuytagsuccess"],
										),
									);
								}, function () use ($player, $tagprice, $transactionKey) : void {
									$this->getEconomyProvider()->addMoney(
										$player,
										$tagprice,
										function (bool $refunded) use ($player, $transactionKey) : void {
											unset($this->pendingTransactions[$transactionKey]);
											if (!$refunded) {
												$this->plugin->getLogger()->warning("KygekTagsShop could not refund a failed tag purchase.");
											}
											$player->sendMessage(
												$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
													"The transaction failed; your tag was not changed.",
											);
										},
									);
								});
							},
						);
					},
				);
				return;
			}
			if ($this->getTagType() === "ITEM") {
				$this->completeItemPurchase($player, $tagid, $transactionKey, null);
				return;
			}

			$this->setData($player, $tagid, function () use ($player, $tagid, $transactionKey) : void {
				unset($this->pendingTransactions[$transactionKey]);
				(new TagBuyEvent($player, $tagid))->call();
				$this->applyTagDisplayName($player, $tagid);
				$this->setUperm($player, $tagid);
				$player->sendMessage(
					$this->plugin->messages["kygektagsshop.info.freebuytagsuccess"],
				);
			}, function () use ($player, $transactionKey) : void {
				unset($this->pendingTransactions[$transactionKey]);
				$player->sendMessage(
					$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
						"The transaction failed; your tag was not changed.",
				);
			});
		}, function () use ($player, $transactionKey) : void {
			unset($this->pendingTransactions[$transactionKey]);
			$player->sendMessage(
				$this->plugin->messages["kygektagsshop.warning.transactionfailed"] ??
					"The transaction failed; your tag was not changed.",
			);
		});
	}

	/**
	 * Gets the display name format from the KygekTagsShop configuration file
	 */
	public function getDisplayNameFormat() : string {
		$value = $this->config["display-name-format"] ?? null;
		return is_string($value) && $value !== "" ? $value : "{displayname} {tag}";
	}

	private function applyTagDisplayName(Player $player, int $tagid) : void {
		$tagName = $this->getTagName($tagid);
		if ($tagName === null) {
			return;
		}
		$player->setDisplayName(
			str_replace(
				["{displayname}", "{tag}"],
				[$player->getName(), $tagName],
				$this->getDisplayNameFormat(),
			),
		);
	}

	/**
	 * Gets the tag ID of a player from KygekTagsShop database
	 */
	private function getData(Player $player, Closure $callback, ?Closure $onError = null) : void {
		$this->data->executeSelect(
			"kygektagsshop.get",
			[
				"player" => strtolower($player->getName()),
			],
			function (array $data) use ($callback) {
				if (empty($data)) {
					$callback(-1);
				} else {
					$row = $data[0] ?? null;
					$tagid = is_array($row) ? ($row["tagid"] ?? null) : null;
					$callback(is_numeric($tagid) ? (int) $tagid : -1);
				}
			},
			$onError,
		);
	}

	/**
	 * Sets tag ID to a player inside KygekTagsShop database
	 */
	private function setData(Player $player, int $tagid, ?Closure $onSuccess = null, ?Closure $onError = null) : void {
		$success = static function () use ($onSuccess) : void {
			$onSuccess?->__invoke();
		};
		$error = static function () use ($onError) : void {
			$onError?->__invoke();
		};
		$this->data->executeChange(
			"kygektagsshop.set_owned_active",
			[
				"player" => strtolower($player->getName()),
				"tagid" => $tagid,
			],
			static function () use ($success) : void {
				$success();
			},
			$error,
		);
	}

	/**
	 * Updates the selected tag without changing ownership.
	 */
	private function setActiveData(
		Player $player,
		int $tagid,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		$this->data->executeChange(
			"kygektagsshop.set_active",
			[
				"player" => strtolower($player->getName()),
				"tagid" => $tagid,
			],
			static function () use ($onSuccess) : void {
				$onSuccess?->__invoke();
			},
			static function () use ($onError) : void {
				$onError?->__invoke();
			},
		);
	}

	/**
	 * Removes an owned tag and selects another owned tag if one remains.
	 */
	private function removeOwnedTag(
		Player $player,
		int $tagid,
		?Closure $onSuccess = null,
		?Closure $onError = null,
	) : void {
		$this->data->executeChange(
			"kygektagsshop.remove_owned_and_select",
			[
				"player" => strtolower($player->getName()),
				"tagid" => $tagid,
			],
			function () use ($player, $onSuccess) : void {
				$this->getPlayerTag($player, function (int $activeTagId) use ($player, $onSuccess) : void {
					if ($activeTagId >= 0) {
						$this->applyTagDisplayName($player, $activeTagId);
					} else {
						$player->setDisplayName($player->getName());
					}
					$onSuccess?->__invoke();
				}, function () use ($player, $onSuccess) : void {
					$player->setDisplayName($player->getName());
					$onSuccess?->__invoke();
				});
			},
			$onError,
		);
	}

	/**
	 * Gets all KygekTagsShop database contents
	 */
	public function getAllData(Closure $callback) : void {
		$this->data->executeSelect("kygektagsshop.getall", [], function (
			array $data,
		) use ($callback) {
			if (empty($data)) {
				$callback($data);
			} else {
				$callback($data[0]);
			}
		});
	}

	/**
	 * Gets the KygekTagsShop database location
	 */
	public function getDataLocation() : string {
		$database = $this->config["database"] ?? null;
		if (!is_array($database) || ($database["type"] ?? null) !== "sqlite") {
			return "";
		}

		$sqlite = $database["sqlite"] ?? null;
		$file = is_array($sqlite) ? ($sqlite["file"] ?? null) : null;
		if (!is_string($file) || $file === "" || $file === ":memory:") {
			return "";
		}

		if (str_starts_with($file, "/") || str_starts_with($file, "\\") || preg_match('/^[A-Za-z]:[\\\\\/]/', $file) === 1) {
			return $file;
		}

		return $this->plugin->getDataFolder() . $file;
	}

	/** @return array{0: string, 1: string}|null */
	private function getTagData(int $tagid) : ?array {
		$tags = $this->getAllTags();
		if ($tags === null || !isset($tags[$tagid])) {
			return null;
		}
		$tag = array_values($tags[$tagid])[0] ?? null;
		return is_array($tag) ? $tag : null;
	}
}
