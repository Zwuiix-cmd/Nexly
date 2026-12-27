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
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneWire;
use pocketmine\block\utils\RedstoneSignalEmitter;
use pocketmine\block\utils\RedstoneWireConnectionType;
use pocketmine\block\utils\SupportType;
use pocketmine\item\Item;
use pocketmine\item\ItemBlock;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use function max;

final class NexlyRedstoneWire extends RedstoneWire
{
	public function asItem() : Item
	{
		// RedstoneWire::asItem() would turn a custom wire into vanilla redstone dust.
		$wire = clone $this;
		$wire->connections = [];
		return new ItemBlock($wire->setOutputSignalStrength(0));
	}

	public function onPostPlace() : void
	{
		parent::onPostPlace();
		$this->onNearbyBlockChange();
	}

	public function onNearbyBlockChange() : void
	{
		$world = $this->position->getWorld();
		if (!$this->getAdjacentSupportType(Facing::DOWN)->hasEdgeSupport()) {
			$world->useBreakOn($this->position);
			return;
		}

		// Compute shape and strength in one write. Running the parent's private
		// connection pass first would alternate between two shapes on every tick.
		$wire = clone $this;
		$wire->refreshConnections();
		$strength = $wire->calculateSignal();
		if ($strength !== $this->getOutputSignalStrength() || $this->connections !== $wire->connections) {
			$world->setBlock($this->position, $wire->setOutputSignalStrength($strength));
			$this->notifyDiagonalWires();
			if ($strength > 0 || $this->getOutputSignalStrength() > 0) {
				$this->notifyAdjacentSupports();
			}
		}
	}

	private function refreshConnections() : void
	{
		$covered = RedstoneComponents::blocksWire($this->getSide(Facing::UP));
		$axes = [];
		foreach (Facing::HORIZONTAL as $face) {
			$side = $this->getSide($face);
			$wire = $this->connectedWires($side, $covered, forSignal: false)[0] ?? null;
			$connection = RedstoneWireConnectionType::NONE;
			if ($wire !== null && $wire->getPosition()->y > $this->position->y
				&& $side->getSupportType(Facing::opposite($face)) === SupportType::FULL) {
				$connection = RedstoneWireConnectionType::UP;
			} elseif ($wire !== null || self::connectsTo($side, Facing::opposite($face))) {
				$connection = RedstoneWireConnectionType::SIDE;
			}
			$this->setConnection($face, $connection);
			if ($connection !== RedstoneWireConnectionType::NONE) {
				$axes[Facing::axis($face)] = true;
			}
		}
		// Extend a single line straight through. Isolated dust forms a cross.
		foreach (Facing::HORIZONTAL as $face) {
			if ($this->getConnection($face) === RedstoneWireConnectionType::NONE
				&& !isset($axes[Facing::axis(Facing::rotateY($face, true))])) {
				$this->setConnection($face, RedstoneWireConnectionType::SIDE);
			}
		}
	}

	private static function connectsTo(Block $side, int $towards) : bool
	{
		if ($side instanceof RedstoneRepeater) {
			return Facing::axis($side->getFacing()) === Facing::axis($towards);
		}
		return $side instanceof RedstoneSignalEmitter || RedstoneComponents::connects($side, $towards);
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if (!parent::onBreak($item, $player, $returnedItems)) {
			return false;
		}
		$this->notifyDiagonalWires();
		if ($this->getOutputSignalStrength() > 0) {
			$this->notifyAdjacentSupports();
		}
		return true;
	}

	private function calculateSignal() : int
	{
		$above = $this->getSide(Facing::UP);
		$conductorAbove = RedstoneComponents::blocksWire($above);
		$signal = 0;
		foreach (Facing::ALL as $face) {
			$neighbour = $this->getSide($face);
			// A wire has to lose one signal level per step, including around closed loops.
			if (!$neighbour instanceof RedstoneWire) {
				$signal = max($signal, Power::from($this, $face, wire: true));
			}
			if ($face !== Facing::UP && $face !== Facing::DOWN) {
				foreach ($this->connectedWires($neighbour, $conductorAbove) as $wire) {
					$signal = max($signal, $wire->getOutputSignalStrength() - 1);
				}
			}
			if ($signal === 15) {
				break;
			}
		}
		return $signal;
	}

	/** @return list<RedstoneWire> Upper branch first for shape, both branches for signal. */
	private function connectedWires(Block $neighbour, bool $covered, bool $forSignal = true) : array
	{
		if ($neighbour instanceof RedstoneWire) {
			return [$neighbour];
		}
		$wires = [];
		if (!$covered) {
			$higher = $neighbour->getSide(Facing::UP);
			if ($higher instanceof RedstoneWire && $higher->hasSameTypeId($this)
				&& (!$forSignal || RedstoneComponents::allowsStepDown($neighbour))) {
				$wires[] = $higher;
			}
		}
		if (!RedstoneComponents::blocksWire($neighbour)) {
			$lower = $neighbour->getSide(Facing::DOWN);
			if ($lower instanceof RedstoneWire && $lower->hasSameTypeId($this)) {
				$wires[] = $lower;
			}
		}
		return $wires;
	}

	/**
	 * Follow the live gradient upstream. A source may be adjacent to the dust
	 * or power it through the solid above a torch. Never cross a diode.
	 * @internal
	 * @param array<int, true> $visited
	 */
	public function receivesFrom(NexlyRedstoneTorch $torch, array &$visited) : bool
	{
		$strength = $this->getOutputSignalStrength();
		$pos = $this->getPosition();
		$hash = \pocketmine\world\World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		if (!$torch->isLit() || $strength === 0 || isset($visited[$hash])) {
			return false;
		}
		$visited[$hash] = true;
		$source = $torch->getPosition();
		if ($strength === 15) {
			foreach (Facing::ALL as $face) {
				$adjacent = $pos->getSide($face);
				if ($source->equals($adjacent) && Power::output($torch, Facing::opposite($face)) > 0) {
					return true;
				}
				if ($adjacent->equals($source->up()) && RedstoneComponents::conducts($this->getSide($face))) {
					return true;
				}
			}
			return false;
		}
		$covered = RedstoneComponents::blocksWire($this->getSide(Facing::UP));
		foreach (Facing::HORIZONTAL as $face) {
			foreach ($this->connectedWires($this->getSide($face), $covered) as $next) {
				if ($next instanceof self && $next->getOutputSignalStrength() === $strength + 1 && $next->receivesFrom($torch, $visited)) {
					return true;
				}
			}
		}
		return false;
	}

	private function notifyDiagonalWires() : void
	{
		$world = $this->position->getWorld();
		foreach ($this->position->sidesAroundAxis(Axis::Y) as $side) {
			foreach ([$side->up(), $side->down()] as $diagonal) {
				if ($world->getBlock($diagonal) instanceof self) {
					$world->notifyNeighbourBlockUpdate($diagonal);
				}
			}
		}
	}

	private function notifyAdjacentSupports() : void
	{
		$world = $this->position->getWorld();
		foreach (Facing::ALL as $face) {
			$support = $this->getSide($face);
			if (RedstoneComponents::conducts($support)) {
				$world->notifyNeighbourBlockUpdate($support->getPosition());
			}
		}
	}
}
