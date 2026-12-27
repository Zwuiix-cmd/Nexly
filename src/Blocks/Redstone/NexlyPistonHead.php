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
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Transparent;
use pocketmine\block\utils\SupportType;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\math\Axis;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class NexlyPistonHead extends Transparent
{
	private int $facing = Facing::UP;
	private bool $sticky = false;

	public function __construct(BlockIdentifier $id, BlockTypeInfo $info, private int $baseId)
	{
		parent::__construct($id, 'Piston Head', $info);
	}

	public static function create(int $headId, int $baseId) : self
	{
		return new self(new BlockIdentifier($headId), new BlockTypeInfo(BlockBreakInfo::pickaxe(1.5)), $baseId);
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		$facing = $this->facing;
		$w->facing($this->facing);
		$w->bool($this->sticky);
		if ($this->facing !== $facing) {
			$this->collisionBoxes = null;
		}
	}

	public function getFacing() : int { return $this->facing; }
	public function isSticky() : bool { return $this->sticky; }
	public function getBaseTypeId() : int { return $this->baseId; }

	public function setFacing(int $facing) : self
	{
		Facing::validate($facing);
		$this->facing = $facing;
		$this->collisionBoxes = null;
		return $this;
	}

	public function setSticky(bool $sticky) : self
	{
		$this->sticky = $sticky;
		return $this;
	}

	public function canBePlaced() : bool { return false; }
	public function canBePlacedAt(Block $blockReplace, Vector3 $clickVector, int $face, bool $isClickedBlock) : bool { return false; }
	public function getDrops(Item $item) : array { return []; }
	public function getSupportType(int $facing) : SupportType { return SupportType::NONE; }

	protected function recalculateCollisionBoxes() : array
	{
		return [AxisAlignedBB::one()->trim(Facing::opposite($this->facing), 0.75), self::rod($this->facing)->trim($this->facing, 0.25)];
	}

	/** @internal */
	public static function rod(int $facing) : AxisAlignedBB
	{
		$axis = Facing::axis($facing);
		$rod = AxisAlignedBB::one();
		foreach ([Axis::X, Axis::Y, Axis::Z] as $side) {
			if ($side !== $axis) {
				$rod->squash($side, 0.375);
			}
		}
		return $rod;
	}

	private function readBase(PistonTransaction $action) : ?Block
	{
		return $action->read($this->position->getSide(Facing::opposite($this->facing)));
	}

	public function getAffectedBlocks() : array
	{
		$action = new PistonTransaction($this->position->getWorld());
		$base = $this->readBase($action);
		if ($base === null || !$action->read($this->position)?->isSameState($this)) {
			return [];
		}
		return $base instanceof NexlyPiston && $base->ownsHead($this) ? $base->getAffectedBlocks() : [$this];
	}

	public function onNearbyBlockChange() : void
	{
		$action = new PistonTransaction($this->position->getWorld());
		$base = $this->readBase($action);
		if ($base !== null && !($base instanceof NexlyPiston && $base->ownsHead($this))
			&& $action->read($this->position)?->isSameState($this)) {
			$action->replace($this->position, VanillaBlocks::AIR());
			$action->apply();
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$action = new PistonTransaction($this->position->getWorld());
		$base = $this->readBase($action);
		if ($base === null || !$action->read($this->position)?->isSameState($this)) {
			return false;
		}
		if ($base instanceof NexlyPiston && $base->ownsHead($this)) {
			return $base->onBreak($item, $player, $returnedItems);
		}
		$action->replace($this->position, VanillaBlocks::AIR());
		return $action->apply();
	}
}
