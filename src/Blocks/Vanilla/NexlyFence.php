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

namespace Nexly\Blocks\Vanilla;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\math\Facing;

class NexlyFence extends Fence implements Waterloggable
{
	use Waterlogging;
	use UpdatesHorizontalConnections;

	protected function connectsTo(Block $block, int $facing) : bool
	{
		if ($block instanceof Fence) {
			return ($this->getTypeId() === BlockTypeIds::NETHER_BRICK_FENCE)
				=== ($block->getTypeId() === BlockTypeIds::NETHER_BRICK_FENCE);
		}
		if ($block instanceof FenceGate) {
			return Facing::axis($block->getFacing()) !== Facing::axis($facing);
		}
		return $this->hasConnectingFace($block, $facing);
	}
}
