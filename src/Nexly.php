<?php

/*
 *  _   _           _
 * | \ | | _____  _| |_   _
 * |  \| |/ _ \ \/ / | | | |
 * | |\  |  __/>  <| | |_| |
 * |_| \_|\___/_/\_\_|\__, |
 *                    |___/
 *
 * Nexly - A modern PocketMine-MP framework for custom blocks and items.
 *
 * This project is free software: you can redistribute it and/or modify
 * it under the terms of the Apache License, Version 2.0 as published by
 * the Apache Software Foundation.
 *
 * @author Zwuiix-cmd
 * @link   https://github.com/Zwuiix-cmd/Nexly
 *
 *
 */

namespace Nexly;

use muqsit\simplepackethandler\SimplePacketHandler;
use Nexly\Blocks\AsyncInitialization;
use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\Redstone\NexlyDetectorRail;
use Nexly\Blocks\Redstone\NexlyHeavyPressurePlate;
use Nexly\Blocks\Redstone\NexlyLightPressurePlate;
use Nexly\Blocks\Redstone\NexlyStonePressurePlate;
use Nexly\Blocks\Redstone\NexlyWeightedPressurePlate;
use Nexly\Blocks\Redstone\NexlyWoodenPressurePlate;
use Nexly\Blocks\Vanilla\Waterloggable;
use Nexly\Events\Impl\BlockRegistryEvent;
use Nexly\Events\Impl\ItemRegistryEvent;
use Nexly\Listeners\AnvilListener;
use Nexly\Listeners\BlockBreakingListener;
use Nexly\Listeners\DetectorRailListener;
use Nexly\Listeners\LadderClimbingListener;
use Nexly\Listeners\WaterFlowListener;
use Nexly\Mappings\BlockMappings;
use Nexly\Mappings\ItemMappings;
use Nexly\Recipes\NexlyRecipes;
use Nexly\Tasks\AsyncRegisterBlocksTask;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ZippedResourcePack;
use pocketmine\scheduler\ClosureTask;
use function array_merge;
use function count;
use function file_get_contents;
use function ksort;
use function str_starts_with;
use function strtolower;
use function substr;
use function version_compare;

class Nexly extends PluginBase
{
	protected function onLoad() : void
	{
		$this->saveDefaultConfig();
		$this->saveResource("config.yml");
	}

	protected function onEnable() : void
	{
		if (!$this->getServer()->useBlockNetworkIdsHashes()) {
			$this->getLogger()->error("Nexly requires block network ID hashes. Set network.block-network-ids-are-hashes to true in pocketmine.yml.");
			throw new DisablePluginException();
		}

		$this->loadResourcePack();

		$config = $this->getConfig();
		if ($config->get("enable-anvil-transactions", true)) {
			$this->getServer()->getPluginManager()->registerEvents(new AnvilListener(), $this);
		}

		if ($config->get("enable-block-breaking", true)) {
			try {
				$this->getServer()->getPluginManager()->registerEvents(new BlockBreakingListener(), $this);
			} catch (\Exception $e) {
				$this->getLogger()->error("Failed to register BlockBreakingListener: " . $e->getMessage());
			}
		}

		if ($config->get("enable-ladder-climbing", true)) {
			try {
				$this->getServer()->getPluginManager()->registerEvents(new LadderClimbingListener(), $this);
			} catch (\Exception $e) {
				$this->getLogger()->error("Failed to register LadderClimbingListener: " . $e->getMessage());
			}
		}

		$ev = new BlockRegistryEvent();
		$ev->trigger();
		$this->getLogger()->notice("Registered " . $ev->getCount() . " blocks.");

		$water = false;
		$detectors = [];
		foreach (BlockMappings::getInstance()->getMappings() as $mapping) {
			$block = $mapping->getBlock();
			$water = $water || $block instanceof Waterloggable;
			if ($block instanceof NexlyDetectorRail || $block instanceof NexlyStonePressurePlate || $block instanceof NexlyWoodenPressurePlate
				|| $block instanceof NexlyWeightedPressurePlate || $block instanceof NexlyHeavyPressurePlate || $block instanceof NexlyLightPressurePlate) {
				$detectors[$block->getTypeId()] = $block;
			}
		}
		if ($water) {
			$this->getServer()->getPluginManager()->registerEvents(new WaterFlowListener($this->getScheduler()), $this);
		}
		$circuits = new DetectorRailListener(...$detectors);
		foreach (BlockMappings::getInstance()->getMappings() as $mapping) {
			$circuits->watchComponents($mapping, $mapping->getBlock());
		}
		if ($circuits->isNeeded()) {
			$this->getServer()->getPluginManager()->registerEvents($circuits, $this);
		}

		$items = ItemMappings::getInstance();
		$before = count($items->getMappings());
		(new ItemRegistryEvent())->trigger();
		$this->getLogger()->notice("Registered " . (count($items->getMappings()) - $before) . " items.");

		$monitor = SimplePacketHandler::createMonitor($this);
		$monitor->monitorOutgoing(function (StartGamePacket $pk, NetworkSession $target) : void {
			$pk->blockPalette = array_merge($pk->blockPalette, BlockMappings::getInstance()->getEntries());
		});

		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(function () : void {
			$pool = $this->getServer()->getAsyncPool();
			$blocks = AsyncInitialization::getBlocks();

			NexlyRecipes::getInstance()->registers($this);
			BlockPalette::getInstance()->apply();

			$this->getLogger()->notice("Sending " . count($blocks) . " blocks to worker threads for registration...");
			$pool->addWorkerStartHook(function (int $worker) use ($pool, $blocks) : void {
				$pool->submitTaskToWorker(new AsyncRegisterBlocksTask($blocks), $worker);
			});
		}), 1);
	}

	/**
	 * Zips the embedded resources/pack folder and adds it to the server resource stack.
	 *
	 * @throws \RuntimeException
	 */
	private function loadResourcePack() : void
	{
		$path = $this->getDataFolder() . "Nexly.zip";
		$zip = new \ZipArchive();
		if (($error = $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) !== true) {
			throw new \RuntimeException("Could not create resource pack $path (ZipArchive error $error)");
		}
		$resources = $this->getResources();
		ksort($resources);
		foreach ($resources as $name => $file) {
			if (!str_starts_with($name, "pack/")) {
				continue;
			}
			// addFromString() rather than addFile(): the source may be inside a PHAR
			$content = file_get_contents($file->getPathname());
			$entry = substr($name, 5);
			// A stable timestamp keeps the same pack hash across server restarts.
			if ($content === false || !$zip->addFromString($entry, $content) || !$zip->setMtimeName($entry, 946684800)) {
				throw new \RuntimeException("Could not add $name to resource pack $path");
			}
		}
		if (!$zip->close()) {
			throw new \RuntimeException("Could not write resource pack $path");
		}

		$pack = new ZippedResourcePack($path);
		$id = strtolower($pack->getPackId());
		$manager = $this->getServer()->getResourcePackManager();
		$stack = $manager->getResourceStack();
		foreach ($stack as $index => $existing) {
			if (strtolower($existing->getPackId()) !== $id) {
				continue;
			}
			if (version_compare($existing->getPackVersion(), $pack->getPackVersion(), ">=")) {
				return;
			}
			$stack[$index] = $pack;
			$manager->setPackEncryptionKey($id, null); // ours is not encrypted
			$manager->setResourceStack($stack);
			return;
		}
		$stack[] = $pack;
		$manager->setResourceStack($stack);
	}
}
