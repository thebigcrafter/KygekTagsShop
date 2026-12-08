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

namespace Kygekraqmak\KygekTagsShop\form;

use Kygekraqmak\KygekTagsShop\TagsShop;
use Kygekraqmak\KygekTagsShop\utils\Replace;
use pocketmine\player\Player;
use Vecnavium\FormsUI\SimpleForm;

class MenuForm {
	protected static function getMain() : TagsShop {
		return TagsShop::getInstance();
	}

	public static function menuForm(Player $player) : void {
		$actions = [];
		if (self::configBool("enable-buying", true)) {
			$actions[] = "buy";
		}
		if (self::configBool("enable-selling", true)) {
			$actions[] = "sell";
		}
		$actions[] = "exit";

		$form = new SimpleForm(function (Player $player, $data = null) use ($actions) {
			if ($data === null) {
				return true;
			}
			$action = is_int($data) ? ($actions[$data] ?? null) : null;
			switch ($action) {
				case "buy":
					TagsShop::getAPI()->getPlayerTag($player, function (
						int $tagid,
					) use ($player) : void {
						if ($tagid !== -1) {
							BuyForm::tagExistsForm($player);
						} else {
							BuyForm::tagsListForm($player);
						}
					});
					break;
				case "sell":
					TagsShop::getAPI()->getPlayerTag($player, function (
						int $tagid,
					) use ($player) : void {
						if ($tagid === -1) {
							SellForm::noTagForm($player);
						} elseif ($tagid >= 0) {
							SellForm::sellTagForm($player, $tagid);
						}
					});
					break;
			}
		});

		$form->setTitle(
			Replace::replaceGeneric(
				$player,
				self::configString("main-title"),
			),
		);
		$form->setContent(
			Replace::replaceGeneric(
				$player,
				self::configString("main-content"),
			),
		);
		foreach ($actions as $action) {
			$button = match ($action) {
				"buy" => "main-buy-button",
				"sell" => "main-sell-button",
				default => "main-exit-button",
			};
			$form->addButton(
				Replace::replaceGeneric($player, self::configString($button)),
			);
		}
		$player->sendForm($form);
	}

	protected static function configString(string $key) : string {
		$value = self::getMain()->config[$key] ?? null;
		return is_string($value) ? $value : "";
	}

	protected static function configBool(string $key, bool $default = false) : bool {
		$value = self::getMain()->config[$key] ?? $default;
		return $value === true;
	}
}
