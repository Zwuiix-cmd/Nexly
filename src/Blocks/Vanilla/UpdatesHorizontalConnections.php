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
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

/**
 * Stores the horizontal links in the block state used by the client permutations.
 */
trait UpdatesHorizontalConnections
{
	abstract protected function connectsTo(Block $block, int $facing) : bool;

	protected function hasConnectingFace(Block $block, int $facing) : bool
	{
		return ConnectionRules::fullFace($block, $facing);
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		$connections = $this->connections;
		parent::describeBlockOnlyState($w);
		if ($this->connections !== $connections) {
			$this->collisionBoxes = null;
		}
	}

	public function setConnectedAt(int $facing, bool $connected) : void
	{
		if ($connected !== $this->isConnectedAt($facing)) {
			parent::setConnectedAt($facing, $connected);
			$this->collisionBoxes = null;
		}
	}

	protected function recalculateConnections() : bool
	{
		$changed = false;
		foreach (Facing::HORIZONTAL as $facing) {
			$other = $this->getSide($facing);
			$connected = ConnectionRules::accepts($this, $other, $facing) ?? $this->connectsTo($other, $facing);
			if ($connected !== $this->isConnectedAt($facing)) {
				$this->setConnectedAt($facing, $connected);
				$changed = true;
			}
		}
		return $changed;
	}

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool
	{
		$this->recalculateConnections();
		return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
	}

	public function onNearbyBlockChange() : void
	{
		if ($this->recalculateConnections()) {
			// A link changes the shape, but doesn't change whether other blocks connect to it.
			$this->position->getWorld()->setBlock($this->position, $this, false);
		}
	}
}
