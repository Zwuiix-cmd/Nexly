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

use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\math\Facing;

final class NexlyRepeater extends RedstoneRepeater
{
	use UpdatesDiodeSignal {
		onPostPlace as private placeDiode;
	}

	public function onPostPlace() : void
	{
		RedstoneTiming::forget($this);
		$this->placeDiode();
	}

	protected function updateSignal(bool $scheduled) : void
	{
		$world = $this->position->getWorld();
		$locked = $this->receivesLock(Facing::rotateY($this->facing, false))
			|| $this->receivesLock(Facing::rotateY($this->facing, true));

		if ($locked !== $this->locked) {
			RedstoneTiming::forget($this);
			$world->setBlock($this->position, (clone $this)->setLocked($locked), false);
			$scheduled = false;
		}
		if ($locked) {
			return;
		}

		$powered = Power::from($this, $this->facing) > 0;
		$delay = $this->delay * self::GAME_TICKS_PER_REDSTONE_TICK;
		if (!$scheduled) {
			if ($powered !== $this->powered) {
				RedstoneTiming::at($this)->schedule($this, $delay);
			}
			return;
		}

		$timer = RedstoneTiming::at($this);
		if (!$timer->consume($this) || ($this->powered && $powered)) {
			return;
		}
		// A pending rising edge survives the end of the input pulse. A short low gap is filtered.
		$next = (clone $this)->setPowered(!$this->powered);
		$world->setBlock($this->position, $next);
		$this->notifyConductor();
		if ($next->isPowered() && !$powered) {
			$timer->schedule($next, $delay);
		}
	}

	private function receivesLock(int $side) : bool
	{
		$source = $this->getSide($side);
		return ($source instanceof RedstoneRepeater || $source instanceof RedstoneComparator)
			&& Power::output($source, Facing::opposite($side)) > 0;
	}
}
