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
use pocketmine\block\RedstoneWire;
use pocketmine\math\Facing;
use function max;

final class NexlyComparator extends RedstoneComparator
{
	use UpdatesDiodeSignal;

	protected function updateSignal(bool $scheduled) : void
	{
		$rear = Power::comparatorInput($this);
		$side = max(
			$this->sideSignal(Facing::rotateY($this->facing, false)),
			$this->sideSignal(Facing::rotateY($this->facing, true))
		);
		$signal = $this->isSubtractMode ? max(0, $rear - $side) : ($rear >= $side ? $rear : 0);
		$powered = $signal > 0;
		if ($signal === $this->signalStrength && $powered === $this->powered) {
			return;
		}

		$world = $this->position->getWorld();
		if ($scheduled) {
			$world->setBlock($this->position, (clone $this)->setPowered($powered)->setOutputSignalStrength($signal));
			$this->notifyConductor();
		} else {
			$world->scheduleDelayedBlockUpdate($this->position, self::GAME_TICKS_PER_REDSTONE_TICK);
		}
	}

	private function sideSignal(int $side) : int
	{
		$source = $this->getSide($side);
		// Bedrock accepts dust and diodes as lateral inputs.
		if ($source instanceof RedstoneWire || $source instanceof RedstoneRepeater || $source instanceof RedstoneComparator) {
			return Power::output($source, Facing::opposite($side));
		}
		return 0;
	}
}
