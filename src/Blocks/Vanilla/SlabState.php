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

use pocketmine\block\Block;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

/**
 * @mixin Slab
 */
trait SlabState
{
	// A full slab still has a minecraft:vertical_half in the custom palette.
	private bool $doubleFromTop = false;

	public function isTopHalf() : bool
	{
		return $this->slabType === SlabType::TOP || ($this->slabType === SlabType::DOUBLE && $this->doubleFromTop);
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		$top = $this->isTopHalf();
		$double = $this->slabType === SlabType::DOUBLE;
		$w->bool($top);
		$w->bool($double);
		$this->doubleFromTop = $double && $top;
		$this->slabType = $double ? SlabType::DOUBLE : ($top ? SlabType::TOP : SlabType::BOTTOM);
	}

	public function setSlabType(SlabType $slabType) : self
	{
		$this->doubleFromTop = $slabType === SlabType::DOUBLE && $this->isTopHalf();
		return parent::setSlabType($slabType);
	}

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool
	{
		// PocketMine sets the type directly before writing the merged block to the transaction.
		$this->doubleFromTop = $blockReplace instanceof Slab && $blockReplace->getSlabType() === SlabType::TOP;
		return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
	}
}
