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
use Vecnavium\FormsUI\CustomForm;
use Vecnavium\FormsUI\SimpleForm;
use function array_keys;
use function in_array;

class BuyForm extends MenuForm {
	public static function tagsListForm(Player $player) : void {
		TagsShop::getAPI()->getPlayerTags($player, function (array $ownedTagIds) use ($player) : void {
			self::availableTagsForm($player, $ownedTagIds);
		});
	}

	/** @param list<int> $ownedTagIds */
	private static function availableTagsForm(Player $player, array $ownedTagIds) : void {
		$tagdisplay = [];
		$tagIds = [];
		$allTags = TagsShop::getAPI()->getAllTags();
		if ($allTags === null) {
			return;
		}
		foreach ($allTags as $tagid => $tags) {
			if (in_array($tagid, $ownedTagIds, true)) {
				continue;
			}
			$tagdisplay[] = array_keys($tags)[0];
			$tagIds[] = $tagid;
		}

		if ($tagdisplay === []) {
			self::noAvailableTagsForm($player);
			return;
		}

		$form = new CustomForm(function (Player $player, $data = null) use ($tagIds) {
			if ($data === null) {
				if (parent::configBool("return-when-closed")) {
					parent::menuForm($player);
				}
				return true;
			}
			if (is_array($data) && isset($data[1]) && is_int($data[1]) && isset($tagIds[$data[1]])) {
				self::confirmBuyForm($player, $tagIds[$data[1]]);
			}
		});

		$form->setTitle(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-title"),
			),
		);
		$form->addLabel(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-content"),
			),
		);
		$form->addDropdown(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-dropdown"),
			),
			$tagdisplay,
		);
		$player->sendForm($form);
	}

	private static function noAvailableTagsForm(Player $player) : void {
		$form = new SimpleForm(function (Player $player, $data = null) : void {
			if ($data === null) {
				if (parent::configBool("return-when-closed")) {
					parent::menuForm($player);
				}
				return;
			}
			parent::menuForm($player);
		});
		$form->setTitle(Replace::replaceGeneric($player, parent::configString("buy-empty-title")));
		$form->setContent(Replace::replaceGeneric($player, parent::configString("buy-empty-content")));
		$form->addButton(Replace::replaceGeneric($player, parent::configString("buy-empty-button")));
		$player->sendForm($form);
	}

	public static function tagExistsForm(Player $player) : void {
		$form = new SimpleForm(function (Player $player, $data = null) {
			if ($data === null) {
				if (parent::configBool("return-when-closed")) {
					self::tagsListForm($player);
				}
				return true;
			}
			if ($data === 0) {
				parent::menuForm($player);
			}
		});
		$form->setTitle(
			Replace::replaceGeneric(
				$player,
				parent::configString("tag-exists-title"),
			),
		);
		$form->setContent(
			Replace::replaceGeneric(
				$player,
				parent::configString("tag-exists-content"),
			),
		);
		$form->addButton(
			Replace::replaceGeneric(
				$player,
				parent::configString("tag-exists-button"),
			),
		);
		$player->sendForm($form);
	}

	public static function confirmBuyForm(Player $player, int $tagid) : void {
		$form = new SimpleForm(function (Player $player, $data = null) use (
			$tagid,
		) {
			if ($data === null) {
				if (parent::configBool("return-when-closed")) {
					self::tagsListForm($player);
				}
				return true;
			}
			switch ($data) {
				case 0:
					TagsShop::getAPI()->setPlayerTag($player, $tagid);
					break;
				case 1:
					self::tagsListForm($player);
					break;
			}
		});

		$form->setTitle(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-confirm-title"),
			),
		);
		$form->setContent(
			Replace::replaceTag(
				$player,
				$tagid,
				parent::configString("buy-confirm-content"),
			),
		);
		$form->addButton(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-confirm-agree-button"),
			),
		);
		$form->addButton(
			Replace::replaceGeneric(
				$player,
				parent::configString("buy-confirm-disagree-button"),
			),
		);
		$player->sendForm($form);
	}
}
