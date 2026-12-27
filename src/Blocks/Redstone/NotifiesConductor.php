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

namespace Nexly\Blocks\Redstone;

use pocketmine\block\Block;
use pocketmine\block\DetectorRail;
use pocketmine\block\Lever;
use pocketmine\block\PressurePlate;
use pocketmine\block\RedstoneTorch;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\player\Player;

/**
 * @mixin Block
 */
trait NotifiesConductor
{
	private function notifyConductor() : void
	{
		// PocketMine queues only immediate neighbours. Also wake mechanisms beyond a powered solid.
		$face = match (true) {
			$this instanceof Lever => Facing::opposite($this->getFacing()->getFacing()),
			$this instanceof RedstoneTorch => Facing::UP,
			$this instanceof DetectorRail, $this instanceof PressurePlate => Facing::DOWN,
			default => Facing::opposite($this->getFacing()), // diode output or button support
		};
		$block = $this->getSide($face);
		if (RedstoneComponents::conducts($block)) {
			$this->position->getWorld()->notifyNeighbourBlockUpdate($block->getPosition());
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if (!parent::onBreak($item, $player, $returnedItems)) {
			return false;
		}
		$this->notifyConductor();
		return true;
	}
}
