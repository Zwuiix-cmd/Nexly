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

declare(strict_types=1);

namespace Nexly\Blocks\Vanilla;

use pocketmine\block\Anvil;
use pocketmine\block\inventory\AnvilInventory;
use pocketmine\entity\object\FallingBlock;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\sound\AnvilBreakSound;
use function round;
use function spl_object_id;

/**
 * Preserve PocketMine's falling entity, damage events, drops and landing sound.
 */
final class NexlyAnvil extends Anvil
{
	public function onHitGround(FallingBlock $blockEntity) : bool
	{
		// PocketMine's wear roll includes the first block even on a one-block fall.
		if (round($blockEntity->getFallDistance()) <= 1 || parent::onHitGround($blockEntity)) {
			return true;
		}

		// FallingBlock only plays the landing sound when a block is placed.
		$blockEntity->setCanSaveWithChunk(false);
		$blockEntity->getWorld()->addSound($blockEntity->getPosition()->add(0, 0.5, 0), new AnvilBreakSound());
		return false;
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		$pos = $this->getPosition();
		if (!$pos->getWorld()->getBlock($pos)->hasSameTypeId($this)) {
			self::closeAt($pos);
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if (!parent::onBreak($item, $player, $returnedItems)) {
			return false;
		}
		self::closeAt($this->getPosition());
		return true;
	}

	/** Each user of one anvil has a separate temporary inventory. */
	public static function closeAt(Position $pos, ?AnvilInventory $used = null) : void
	{
		$world = $pos->getWorld();
		$windows = [];
		foreach ($world->getPlayers() as $player) {
			$window = $player->getCurrentWindow();
			if ($window instanceof AnvilInventory && $window->getHolder()->equals($pos)) {
				$windows[spl_object_id($window)] = $window;
			}
		}
		if ($used !== null) {
			$windows[spl_object_id($used)] = $used;
		}
		foreach ($windows as $window) {
			foreach ($window->getViewers() as $viewer) {
				if ($viewer->getCurrentWindow() === $window) {
					$viewer->removeCurrentWindow();
				}
			}
		}
	}
}
