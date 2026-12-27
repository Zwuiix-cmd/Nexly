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

use pocketmine\block\Wheat;
use pocketmine\item\Item;
use pocketmine\item\ItemBlock;

/**
 * Keep the custom crop ID when planting seeds, harvesting and picking the block.
 */
class NexlyWheat extends Wheat
{
	public function asItem() : Item
	{
		return new ItemBlock((clone $this)->setAge(0));
	}

	public function getDropsForCompatibleTool(Item $item) : array
	{
		$drops = parent::getDropsForCompatibleTool($item);
		foreach ($drops as $i => $drop) {
			if ($drop instanceof \pocketmine\item\WheatSeeds) {
				$drops[$i] = $this->asItem()->setCount($drop->getCount());
			}
		}
		return $drops;
	}
}
