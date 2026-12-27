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

use Nexly\Blocks\Vanilla\NexlyAnvil;
use Nexly\Blocks\Vanilla\TraitBlock;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Door;
use pocketmine\block\DoublePlant;
use pocketmine\block\Transparent;
use pocketmine\block\utils\SupportType;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;
use pocketmine\world\Position;
use function abs;
use function count;

final class NexlyPiston extends Transparent
{
	private const DELAY = 2;

	private int $facing = Facing::UP;
	private bool $extended = false;
	private bool $sticky = false;

	public function __construct(BlockIdentifier $id, string $name, BlockTypeInfo $info, private int $headId, private ?int $honeyTypeId = null)
	{
		parent::__construct($id, $name, $info);
	}

	public function describeBlockItemState(RuntimeDataDescriber $w) : void
	{
		$w->bool($this->sticky);
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		$facing = $this->facing;
		$extended = $this->extended;
		$w->facing($this->facing);
		$w->bool($this->extended);
		if ($this->facing !== $facing || $this->extended !== $extended) {
			$this->collisionBoxes = null;
		}
	}

	public function getFacing() : int { return $this->facing; }
	public function isExtended() : bool { return $this->extended; }
	public function isSticky() : bool { return $this->sticky; }
	public function getName() : string { return $this->sticky ? 'Sticky ' . parent::getName() : parent::getName(); }

	public function setFacing(int $facing) : self
	{
		Facing::validate($facing);
		$this->facing = $facing;
		$this->collisionBoxes = null;
		return $this;
	}

	public function setExtended(bool $extended) : self
	{
		$this->extended = $extended;
		$this->collisionBoxes = null;
		return $this;
	}

	public function setSticky(bool $sticky) : self
	{
		$this->sticky = $sticky;
		return $this;
	}

	protected function recalculateCollisionBoxes() : array
	{
		if (!$this->extended) {
			return [AxisAlignedBB::one()];
		}
		return [AxisAlignedBB::one()->trim($this->facing, 0.25), NexlyPistonHead::rod($this->facing)->trim(Facing::opposite($this->facing), 0.75)];
	}

	public function getSupportType(int $facing) : SupportType
	{
		if (!$this->extended || $facing === Facing::opposite($this->facing)) {
			return SupportType::FULL;
		}
		return $facing === $this->facing ? SupportType::NONE : SupportType::CENTER;
	}

	public function canBePlacedAt(Block $blockReplace, Vector3 $clickVector, int $face, bool $isClickedBlock) : bool
	{
		$position = $blockReplace->getPosition();
		$replace = (new PistonTransaction($position->getWorld()))->read($position);
		return $replace !== null && $replace->getIdInfo()->getTileClass() === null
			&& parent::canBePlacedAt($blockReplace, $clickVector, $face, $isClickedBlock);
	}

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool
	{
		$facing = $face;
		if ($player !== null) {
			$facing = Facing::opposite($player->getHorizontalFacing());
			$position = $blockReplace->getPosition();
			$playerPosition = $player->getPosition();
			if (abs($playerPosition->getFloorX() - $position->getFloorX()) < 2
				&& abs($playerPosition->getFloorZ() - $position->getFloorZ()) < 2) {
				$bounds = $player->getBoundingBox();
				if ($position->y < $bounds->minY) {
					$facing = Facing::UP;
				} elseif ($bounds->maxY < $position->y) {
					$facing = Facing::DOWN;
				}
			}
		}
		$this->setFacing($facing)->setExtended(false);
		return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
	}

	public function onPostPlace() : void
	{
		$this->onNearbyBlockChange();
	}

	public function onNearbyBlockChange() : void
	{
		$world = $this->position->getWorld();
		$head = (new PistonTransaction($world))->read($this->position->getSide($this->facing));
		if ($head !== null && (($this->extended && !$this->ownsHead($head)) || $this->isPowered() !== $this->extended)) {
			$world->scheduleDelayedBlockUpdate($this->position, self::DELAY);
		}
	}

	public function onScheduledUpdate() : void
	{
		$world = $this->position->getWorld();
		$action = new PistonTransaction($world);
		if (!$action->read($this->position)?->isSameState($this)) {
			return;
		}
		$headPosition = $this->position->getSide($this->facing);
		$head = $action->read($headPosition);
		if ($head === null) {
			return;
		}

		$powered = $this->isPowered();
		if ($this->extended) {
			if (!$this->ownsHead($head)) {
				$action->replace($this->position, (clone $this)->setExtended(false));
				$displacement = PistonDisplacement::collect($world, $this->position, $this->facing, false, []);
				if ($action->apply()) {
					$displacement->apply();
				}
				return;
			}
			if ($powered) {
				return;
			}
		} elseif (!$powered) {
			return;
		}

		$read = static fn(int $x, int $y, int $z) : ?Block => $action->read(new Vector3($x, $y, $z));
		$plan = $powered
			? PistonPlanner::planExtension($this->position, $this->facing, $read, honeyTypeId: $this->honeyTypeId)
			: PistonPlanner::planRetraction($this->position, $this->facing, $this->sticky, $head, $read, honeyTypeId: $this->honeyTypeId);
		if ($plan === null) {
			return;
		}

		$drops = [];
		$air = VanillaBlocks::AIR();
		foreach ($plan['popped'] as ['block' => $block]) {
			$parts = $block->getAffectedBlocks();
			$expected = match (true) {
				$block instanceof TraitBlock => $block->getPartCount(),
				$block instanceof Door, $block instanceof DoublePlant => 2,
				default => 1,
			};
			if (count($parts) !== $expected) {
				return;
			}
			foreach ($parts as $part) {
				$position = $part->getPosition();
				$key = $position->getFloorX() . ':' . $position->getFloorY() . ':' . $position->getFloorZ();
				if (isset($drops[$key])) {
					continue;
				}
				// Revalidate every cell, including parts outside the piston's direct path.
				if (!$part->hasSameTypeId($block) || !$action->read($position)?->isSameState($part)) {
					return;
				}
				$action->replace($position, $air);
				$drops[$key] = [$position, $part->getDrops(VanillaItems::AIR())];
			}
		}
		$moves = $plan['moves'];
		foreach ($moves as ['block' => $block]) {
			if (!self::isSingleBlock($block)) {
				if ($powered) {
					return;
				}
				$moves = [];
				break;
			}
		}
		if (!$powered) {
			$action->replace($headPosition, $air);
		}
		foreach ($moves as ['from' => $from]) {
			$action->replace($from, $air);
		}
		foreach ($moves as ['from' => $from, 'to' => $to, 'block' => $block]) {
			$action->move($from, $to, $block);
		}
		if ($powered) {
			$action->replace($headPosition, NexlyPistonHead::create($this->headId, $this->getTypeId())->setFacing($this->facing)->setSticky($this->sticky));
		}
		$action->replace($this->position, (clone $this)->setExtended($powered));
		$displacement = PistonDisplacement::collect($world, $this->position, $this->facing, $powered, $moves);
		if ($action->apply()) {
			$displacement->apply();
			foreach ($moves as ['from' => $from, 'block' => $block]) {
				if ($block instanceof NexlyAnvil) {
					NexlyAnvil::closeAt(Position::fromObject($from, $world));
				}
			}
			$world->addSound($this->position->add(0.5, 0.5, 0.5), new PistonSound($powered));
			foreach ($drops as [$position, $items]) {
				foreach ($items as $item) {
					$world->dropItem($position->add(0.5, 0.5, 0.5), $item);
				}
			}
		}
	}

	private function isPowered() : bool
	{
		foreach (Facing::ALL as $face) {
			if ($face !== $this->facing && Power::from($this, $face) > 0) {
				return true;
			}
		}
		return false;
	}

	private static function isSingleBlock(Block $block) : bool
	{
		$parts = $block->getAffectedBlocks();
		return count($parts) === 1 && $parts[0]->getPosition()->equals($block->getPosition());
	}

	public function ownsHead(Block $head) : bool
	{
		return $this->extended && $head instanceof NexlyPistonHead && $head->getTypeId() === $this->headId
			&& $head->getBaseTypeId() === $this->getTypeId() && $head->getFacing() === $this->facing
			&& $head->isSticky() === $this->sticky;
	}

	public function getAffectedBlocks() : array
	{
		$action = new PistonTransaction($this->position->getWorld());
		if (!$action->read($this->position)?->isSameState($this)
			|| ($this->extended && $action->read($this->position->getSide($this->facing)) === null)) {
			return [];
		}
		return [$this];
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$action = new PistonTransaction($this->position->getWorld());
		if (!$action->read($this->position)?->isSameState($this)) {
			return false;
		}
		if ($this->extended) {
			$position = $this->position->getSide($this->facing);
			$head = $action->read($position);
			if ($head === null) {
				return false;
			}
			if ($this->ownsHead($head)) {
				$action->replace($position, VanillaBlocks::AIR());
			}
		}
		$action->replace($this->position, VanillaBlocks::AIR());
		return $action->apply();
	}
}
