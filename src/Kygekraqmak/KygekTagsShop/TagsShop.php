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

use _64FF00\PurePerms\PurePerms;
use AxolotlBucketLabs\EconomyProviderAPI\EconomyProvider;
use AxolotlBucketLabs\EconomyProviderAPI\EconomyProviderAPI;
use AxolotlBucketLabs\EconomyProviderAPI\exception\MissingProviderDependencyException;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerEntityInteractEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use pocketmine\utils\TextFormat as TF;
use poggit\libasynql\DataConnector;
use poggit\libasynql\libasynql;
use thebigcrafter\Hydrogen\HConfig;
use thebigcrafter\Hydrogen\Hydrogen;
use function array_merge;
use function array_walk;
use function file_exists;
use function is_array;
use function rename;

class TagsShop extends PluginBase implements Listener {
	private const ROOT = "kygektagsshop";
	public const INFO = TF::GREEN;
	public const WARNING = TF::RED;

	/** @var array<string, mixed> */
	public array $config;

	public DataConnector $data;
	private string $prefix = TF::YELLOW . "[KygekTagsShop] " . TF::RESET;

	public bool $economyEnabled = false;
	private ?EconomyProvider $economyProvider = null;

	public bool $purePermsEnabled = false;
	private ?PurePerms $purePerms = null;

	private static ?TagsActions $api = null;
	private static ?self $instance = null;

	/** @var list<string> */
	private array $lang = ["de", "en", "es", "fr", "id", "ro", "tr", "vi", "ru"];
	/** @var array<string, string> */
	public array $messages = [];
	/** @var array<string, string> */
	private array $defaultMessages = [];

	/**
	 * Returns an instance of KygekTagsShop API
	 */
	public static function getAPI() : TagsActions {
		if (self::$api === null) {
			throw new \LogicException("KygekTagsShop API is not initialized");
		}
		return self::$api;
	}

	public static function getInstance() : self {
		if (self::$instance === null) {
			throw new \LogicException("KygekTagsShop is not initialized");
		}
		return self::$instance;
	}

	protected function onEnable() : void {
		self::$instance = $this;
		$this->migrateConfig();

		$this->config = [];
		foreach ($this->getConfig()->getAll() as $key => $value) {
			if (is_string($key)) {
				$this->config[$key] = $value;
			}
		}
		$db = libasynql::create($this, $this->config["database"], [
			"mysql" => "mysql.sql",
			"sqlite" => "sqlite.sql",
		]);
		$db->executeGeneric("kygektagsshop.init");
		$db->waitAll();
		$this->data = $db;

		$configPrefix = $this->config["prefix"] ?? null;
		$this->prefix = !is_string($configPrefix) || $configPrefix === ""
			? TF::YELLOW . "[KygekTagsShop] " . TF::RESET
			: $configPrefix;

		$this->defaultMessages = [
			self::ROOT . ".warning.filemissing" =>
			$this->prefix .
				self::WARNING .
				"Config and/or data file cannot be found, please restart the server!",
			self::ROOT . ".warning.notplayer" =>
			$this->prefix .
				self::WARNING .
				"You can only execute this command in-game!",
			self::ROOT . ".warning.nopermission" =>
			$this->prefix .
				self::WARNING .
				"You do not have permission to use this command!",
			self::ROOT . ".warning.playerhastag" =>
			$this->prefix .
				self::WARNING .
				"You cannot buy tags because you have owned a tag!",
			self::ROOT . ".warning.playerhasnotag" =>
			$this->prefix .
				self::WARNING .
				"You cannot buy tags because you haven't owned a tag!",
			self::ROOT . ".warning.buyingdisabled" =>
			$this->prefix .
				self::WARNING .
				"Buying tags is disabled!",
			self::ROOT . ".warning.sellingdisabled" =>
			$this->prefix .
				self::WARNING .
				"Selling tags is disabled!",
			self::ROOT . ".warning.notenoughmoney" =>
			$this->prefix .
				self::WARNING .
				"You need {price} more to buy this tag!",
			self::ROOT . ".warning.transactionfailed" =>
			$this->prefix .
				self::WARNING .
				"The transaction failed; your tag was not changed.",
			self::ROOT . ".warning.invalidtagvoucher" =>
			$this->prefix .
				self::WARNING .
				"This tag voucher is invalid or its tag no longer exists.",
			self::ROOT . ".warning.playeralreadyowns" =>
			$this->prefix .
				self::WARNING .
				"You already own this tag, so the voucher was not used.",
			self::ROOT . ".warning.inventoryfull" =>
			$this->prefix .
				self::WARNING .
				"You need an empty inventory slot to receive this tag voucher.",
			self::ROOT . ".warning.tagnotfound" =>
			$this->prefix .
				self::WARNING .
				"No configured tag matches {tag}.",
			self::ROOT . ".warning.playernotfound" =>
			$this->prefix .
				self::WARNING .
				"Player {player} is not online.",
			self::ROOT . ".info.economybuytagsuccess" =>
			$this->prefix .
				self::INFO .
				"Successfully set your tag for {price}",
			self::ROOT . ".info.economybuyvouchersuccess" =>
			$this->prefix .
				self::INFO .
				"Purchased a tag voucher for {price}. Right-click to claim it.",
			self::ROOT . ".info.freebuytagsuccess" =>
			$this->prefix . self::INFO . "Successfully set your tag",
			self::ROOT . ".info.freebuyvouchersuccess" =>
			$this->prefix . self::INFO . "Received a tag voucher. Right-click to claim it.",
			self::ROOT . ".info.economyselltagsuccess" =>
			$this->prefix .
				self::INFO .
				"Successfully sold your tag for {price}",
			self::ROOT . ".info.freeselltagsuccess" =>
			$this->prefix . self::INFO . "Successfully sold your tag",
			self::ROOT . ".info.tagvoucherclaimed" =>
			$this->prefix . self::INFO . "You claimed the {tag} tag.",
			self::ROOT . ".info.tagvoucherreceived" =>
			$this->prefix . self::INFO . "Received a tag voucher for {tag}.",
			self::ROOT . ".info.tagvisualreceived" =>
			$this->prefix . self::INFO . "Your active tag is now {tag}.",
			self::ROOT . ".info.tagvouchergiven" =>
			$this->prefix . self::INFO . "Gave {player} a voucher for {tag}.",
			self::ROOT . ".info.tagvisualgiven" =>
			$this->prefix . self::INFO . "Granted {tag} to {player}.",
			self::ROOT .
				".notice.outdatedconfig" => "Your configuration file is outdated, updating the config.yml...",
			self::ROOT .
				".notice.oldconfiginfo" => "The old configuration file can be found at config_old.yml",
			self::ROOT .
				".notice.noeconomyapi" => "SimpleEconomy is not installed or enabled, all tags will be free",
			self::ROOT .
				"notice.pureperms" => "PurePerms plugin not installed or activated, some features will be disabled",
			self::ROOT .
				".error.notags" => "Tags cannot be empty, disabling plugin...",
		];

		$this->initializeLangs();
		HConfig::verifyConfigVersion($this->getConfig(), "1.2.0");

		if (($this->config["enable-economy"] ?? true) === true) {
			EconomyProviderAPI::init();
			try {
				$this->economyProvider = EconomyProviderAPI::getProvider("simpleeconomy");
				$this->economyEnabled = true;
			} catch (MissingProviderDependencyException) {
				if ($this->config["notify-no-economyapi"] === true) {
					$this->getLogger()->notice(
						$this->messages["kygektagsshop.notice.noeconomyapi"],
					);
				}
			}
		}

		$purePerms = $this->getServer()->getPluginManager()->getPlugin("PurePerms");
		if (!$purePerms instanceof PurePerms) {
			if ($this->config["notify-no-pureperms"] === true) {
				$this->getLogger()->notice(
					$this->messages["kygektagsshop.notice.pureperms"],
				);
			}
		} else {
			$this->purePermsEnabled = true;
			$this->purePerms = $purePerms;
		}

		if (empty($this->config["tags"])) {
			$this->getLogger()->error(
				$this->messages["kygektagsshop.error.notags"],
			);
			$this->getServer()
				->getPluginManager()
				->disablePlugin($this);
			return;
		}

		$commandDescription = $this->config["command-desc"] ?? null;
		$cmddesc = is_string($commandDescription) && $commandDescription !== ""
			? $commandDescription
			: "Buy tags here!";
		$rawAliases = $this->config["command-aliases"] ?? [];
		$cmdalias = is_array($rawAliases)
			? array_values(array_unique(array_merge(
				["tag"],
				array_filter($rawAliases, static fn(mixed $alias): bool => is_string($alias)),
			)))
			: [];
		$this->getServer()
			->getPluginManager()
			->registerEvents($this, $this);
		$this->getServer()
			->getCommandMap()
			->register(
				"KygekTagsShop",
				new Commands($this, $cmddesc, $cmdalias),
			);
		self::$api = new TagsActions(
			$this,
			$this->config,
			$this->data,
			$this->economyEnabled,
			$this->purePermsEnabled,
			$this->economyProvider,
		);
		Hydrogen::checkForUpdates($this);
	}

	private function migrateConfig() : void {
		$config = $this->getConfig();
		$defaults = [
			"enable-economy" => true,
			"enable-buying" => true,
			"enable-selling" => true,
			"tag-type" => "VISUAL",
			"main-locker-button" => "Tag Locker",
			"buy-empty-title" => "KygekTagsShop - Buy Tag",
			"buy-empty-content" => "You already own every configured tag.",
			"buy-empty-button" => "Back",
			"locker-title" => "KygekTagsShop - Tag Locker",
			"locker-content" => "Select a tag to make it active.",
			"locker-empty-content" => "You do not own any tags yet.",
			"locker-active-prefix" => "§a[Active] §r",
			"locker-unequip-button" => "Unequip active tag",
			"locker-back-button" => "Back",
		];
		$changed = false;
		foreach ($defaults as $key => $default) {
			if ($config->get($key) === null) {
				$config->set($key, $default);
				$changed = true;
			}
		}

		if ($config->get("buy-content") === "What tag do you want to buy? You can only have 1 tag at a time!") {
			$config->set("buy-content", "What tag do you want to buy? You can own multiple tags.");
			$changed = true;
		}
		if ($config->get("config-version") !== "1.2.0") {
			$config->set("config-version", "1.2.0");
			$changed = true;
		}

		if ($changed) {
			$config->save();
		}
	}

	private function initializeLangs() : void {
		foreach ($this->lang as $lang) {
			$this->saveResource("lang/" . $lang . ".yml", true);
			$langf = new Config(
				$this->getDataFolder() . "lang/" . $lang . ".yml",
				Config::YAML,
			);
			if ($this->config["language"] !== $lang) {
				continue;
			}

			$langc = $langf->getAll();
			$info = $langc["info"] ?? [];
			$warning = $langc["warning"] ?? [];
			if (is_array($info)) {
				foreach ($info as $key => $value) {
					if (is_string($key) && is_string($value)) {
						$this->messages[$key] = $this->prefix . self::INFO . $value;
					}
				}
			}
			if (is_array($warning)) {
				foreach ($warning as $key => $value) {
					if (is_string($key) && is_string($value)) {
						$this->messages[$key] = $this->prefix . self::WARNING . $value;
					}
				}
			}
			foreach ($langc as $key => $value) {
				if (is_string($key) && !is_array($value) && is_string($value)) {
					$this->messages[$key] = $value;
				}
			}

			// Fixes language if some keys are missing
			foreach ($this->defaultMessages as $key => $value) {
				if (!isset($this->messages[$key])) {
					$this->messages[$key] = $value;
				}
			}
		}

		if (!empty($this->messages)) {
			return;
		}
		$this->getLogger()->warning(
			"Unknown language in configuration file, using English...",
		);
		$this->messages = $this->defaultMessages;
	}

	public function onJoin(PlayerJoinEvent $event) : void {
		$player = $event->getPlayer();

		if (!$this->fileExists()) {
			$player->sendMessage(
				$this->messages["kygektagsshop.warning.filemissing"],
			);
			return;
		}
		self::getAPI()->getPlayerTag($player, function (int $tagid) use (
			$player,
		) : void {
			if ($tagid >= 0 && self::getAPI()->tagExists($tagid)) {
				self::getAPI()->selectPlayerTag($player, $tagid);
			}
		});
	}

	/** @priority HIGHEST */
	public function onVoucherUseOnBlock(PlayerInteractEvent $event) : void {
		if ($event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK) {
			return;
		}
		$item = $event->getItem();
		$api = self::getAPI();
		if (!$api->isTagVoucher($item)) {
			return;
		}
		$event->setUseItem(false);
		$api->claimTagVoucher($event->getPlayer(), $item);
	}

	/** @priority HIGHEST */
	public function onVoucherUse(PlayerItemUseEvent $event) : void {
		$item = $event->getItem();
		$api = self::getAPI();
		if (!$api->isTagVoucher($item)) {
			return;
		}
		$event->cancel();
		$api->claimTagVoucher($event->getPlayer(), $item);
	}

	/** @priority HIGHEST */
	public function onVoucherUseOnEntity(PlayerEntityInteractEvent $event) : void {
		$player = $event->getPlayer();
		$item = $player->getInventory()->getItemInHand();
		$api = self::getAPI();
		if (!$api->isTagVoucher($item)) {
			return;
		}
		$event->cancel();
		$api->claimTagVoucher($player, $item);
	}

	public function fileExists() : bool {
		$config = $this->getDataFolder() . "config.yml";
		$data = self::getAPI()->getDataLocation();
		return file_exists($config) || ($data !== "" && file_exists($data));
	}

	public function getPurePerms() : PurePerms {
		if ($this->purePerms === null) {
			throw new \LogicException("PurePerms is not enabled");
		}
		return $this->purePerms;
	}
}
