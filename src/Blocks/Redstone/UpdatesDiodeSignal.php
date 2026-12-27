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

use pocketmine\block\utils\SupportType;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * @internal
 */
trait UpdatesDiodeSignal
{
	use NotifiesConductor;

	private const GAME_TICKS_PER_REDSTONE_TICK = 2;

	abstract protected function updateSignal(bool $scheduled) : void;

	public function onPostPlace() : void
	{
		parent::onPostPlace();
		$this->onNearbyBlockChange();
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$changed = parent::onInteract($item, $face, $clickVector, $player, $returnedItems);
		if ($changed) {
			$this->updateSignal(false);
		}
		return $changed;
	}

	public function onNearbyBlockChange() : void
	{
		if ($this->getAdjacentSupportType(Facing::DOWN) === SupportType::NONE) {
			parent::onNearbyBlockChange();
			return;
		}
		$this->updateSignal(false);
	}

	public function onScheduledUpdate() : void
	{
		if ($this->getAdjacentSupportType(Facing::DOWN) !== SupportType::NONE) {
			$this->updateSignal(true);
		}
	}
}
