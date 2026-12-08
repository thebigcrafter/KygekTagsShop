<?php

/*
 * A form for viewing and selecting a player's owned tags.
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
use function is_int;

class TagsLockerForm extends MenuForm {
	public static function show(Player $player) : void {
		$api = TagsShop::getAPI();
		$api->getPlayerTags($player, function (array $ownedTagIds) use ($player, $api) : void {
			$api->getPlayerTag($player, function (int $activeTagId) use ($player, $api, $ownedTagIds) : void {
					$tagButtons = [];
				$actions = [];
				foreach ($ownedTagIds as $tagid) {
					$tagName = $api->getTagName($tagid);
					if ($tagName === null) {
						continue;
					}
					$actions[] = $tagid;
					$label = $tagid === $activeTagId
						? parent::configString("locker-active-prefix") . $tagName
						: $tagName;
					$tagButtons[] = $label;
				}

				if ($activeTagId >= 0) {
					$actions[] = -1;
				}
				$actions[] = -2;

				$form = new SimpleForm(function (Player $player, $data = null) use ($actions) {
					if ($data === null) {
						if (parent::configBool("return-when-closed")) {
							parent::menuForm($player);
						}
						return true;
					}
					if (!is_int($data) || !isset($actions[$data])) {
						return true;
					}

					$action = $actions[$data];
					if ($action >= 0) {
						TagsShop::getAPI()->selectPlayerTag($player, $action);
					} elseif ($action === -1) {
						TagsShop::getAPI()->clearActiveTag($player);
					} else {
						parent::menuForm($player);
					}
				});

				$form->setTitle(Replace::replaceGeneric($player, parent::configString("locker-title")));
				$form->setContent(Replace::replaceGeneric(
					$player,
					$tagButtons === [] ? parent::configString("locker-empty-content") : parent::configString("locker-content"),
				));

				foreach ($tagButtons as $label) {
					$form->addButton(Replace::replaceGeneric($player, $label));
				}

				if ($activeTagId >= 0) {
					$form->addButton(Replace::replaceGeneric($player, parent::configString("locker-unequip-button")));
				}

				$form->addButton(Replace::replaceGeneric($player, parent::configString("locker-back-button")));
				$player->sendForm($form);
			});
		});
	}
}
