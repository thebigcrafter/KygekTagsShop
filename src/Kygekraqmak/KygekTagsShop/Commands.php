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

use Kygekraqmak\KygekTagsShop\form\MenuForm;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\utils\TextFormat;
use function str_ends_with;
use function str_replace;
use function strtolower;

class Commands extends Command implements PluginOwned {
	/** @var TagsShop */
	private $main;

	public function __construct(TagsShop $main, string $desc, array $aliases) {
		$this->main = $main;
		$desc = empty($desc) ? "Buy and sell your tags using money" : $desc;

		parent::__construct("tagsshop");
		$this->setAliases($aliases);
		$this->setUsage("/tagsshop [give <tag-id-or-name> <player> [item|visual]]");
		$this->setDescription($desc);
	}

	public function execute(
		CommandSender $sender,
		string $commandLabel,
		array $args,
	) : bool {
		$plugin = $this->getOwningPlugin();
		$label = strtolower($commandLabel);
		$shortTagCommand = $label === "tag" || str_ends_with($label, ":tag");
		$giveCommand = $shortTagCommand || strtolower($args[0] ?? "") === "give";
		if ($giveCommand) {
			if (!$sender->hasPermission("kygektagsshop.give")) {
				$sender->sendMessage($plugin->messages["kygektagsshop.warning.nopermission"]);
				return true;
			}

			$offset = $shortTagCommand ? 0 : 1;
			if (!isset($args[$offset], $args[$offset + 1]) || count($args) > $offset + 3) {
				$sender->sendMessage("Usage: /tag <tag-id-or-name> <player> [item|visual]");
				return true;
			}
			$tagId = TagsShop::getAPI()->findTagId($args[$offset]);
			if ($tagId === null) {
				$sender->sendMessage(str_replace("{tag}", $args[$offset], $plugin->messages["kygektagsshop.warning.tagnotfound"]));
				return true;
			}
			$target = $plugin->getServer()->getPlayerExact($args[$offset + 1]);
			if ($target === null) {
				$sender->sendMessage(str_replace("{player}", $args[$offset + 1], $plugin->messages["kygektagsshop.warning.playernotfound"]));
				return true;
			}

			$type = strtolower($args[$offset + 2] ?? TagsShop::getAPI()->getTagType());
			if ($type !== "item" && $type !== "visual") {
				$sender->sendMessage("Usage: /tag <tag-id-or-name> <player> [item|visual]");
				return true;
			}
			$tagName = TagsShop::getAPI()->getTagName($tagId) ?? $args[$offset];
			$cleanTagName = TextFormat::clean($tagName);
			if ($type === "item") {
				TagsShop::getAPI()->giveTagVoucher(
					$target,
					$tagId,
					function () use ($sender, $target, $plugin, $cleanTagName) : void {
						$target->sendMessage(str_replace("{tag}", $cleanTagName, $plugin->messages["kygektagsshop.info.tagvoucherreceived"]));
						$message = str_replace(["{player}", "{tag}"], [$target->getName(), $cleanTagName], $plugin->messages["kygektagsshop.info.tagvouchergiven"]);
						$sender->sendMessage($message);
					},
					function () use ($sender, $target, $plugin) : void {
						$target->sendMessage($plugin->messages["kygektagsshop.warning.inventoryfull"]);
						$sender->sendMessage($plugin->messages["kygektagsshop.warning.inventoryfull"]);
					},
				);
				return true;
			}

			TagsShop::getAPI()->grantPlayerTag(
				$target,
				$tagId,
				activate: true,
				onSuccess: function () use ($sender, $target, $plugin, $cleanTagName) : void {
					$target->sendMessage(str_replace("{tag}", $cleanTagName, $plugin->messages["kygektagsshop.info.tagvisualreceived"]));
					$message = str_replace(["{player}", "{tag}"], [$target->getName(), $cleanTagName], $plugin->messages["kygektagsshop.info.tagvisualgiven"]);
					$sender->sendMessage($message);
				},
				onError: function () use ($sender, $plugin) : void {
					$sender->sendMessage($plugin->messages["kygektagsshop.warning.transactionfailed"]);
				},
			);
			return true;
		}

		if (!$sender instanceof Player) {
			$sender->sendMessage(
				$plugin->messages["kygektagsshop.warning.notplayer"],
			);
			return true;
		}

		if (!$sender->hasPermission("kygektagsshop.tags")) {
			$sender->sendMessage(
				$plugin->messages["kygektagsshop.warning.nopermission"],
			);
			return true;
		}

		if (!$plugin->fileExists()) {
			$sender->sendMessage(
				$plugin->messages["kygektagsshop.warning.filemissing"],
			);
			return true;
		}

		MenuForm::menuForm($sender);
		return true;
	}

	public function getOwningPlugin() : TagsShop {
		return $this->main;
	}
}
