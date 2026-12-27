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
use pocketmine\block\Door;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

/**
 * @mixin Door
 */
trait DoorPlacement
{
	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool
	{
		if (!parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player)) {
			return false;
		}

		// Count both heights. A neighbouring single door has priority over the solid-face tie break.
		$right = Facing::rotateY($this->getFacing(), true);
		[$leftBlocks, $leftDoor] = $this->hingeSide($tx, Facing::opposite($right));
		[$rightBlocks, $rightDoor] = $this->hingeSide($tx, $right);
		$this->setHingeRight(($leftDoor && !$rightDoor) || $leftBlocks < $rightBlocks);
		$tx->addBlock($this->position, $this);
		$tx->addBlock($this->position->up(), (clone $this)->setTop(true));
		return true;
	}

	/** @return array{int, bool} */
	private function hingeSide(BlockTransaction $tx, int $face) : array
	{
		$pos = $this->position->getSide($face);
		$lower = $tx->fetchBlock($pos);
		$upper = $tx->fetchBlock($pos->up());
		return [
			(int) $lower->isFullCube() + (int) $upper->isFullCube(),
			$lower instanceof Door || $upper instanceof Door
		];
	}
}
