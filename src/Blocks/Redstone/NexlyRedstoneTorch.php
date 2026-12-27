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

use pocketmine\block\RedstoneTorch;
use pocketmine\math\Facing;
use pocketmine\world\sound\FizzSound;

final class NexlyRedstoneTorch extends RedstoneTorch
{
	use NotifiesConductor;

	private const INVERSION_DELAY_TICKS = 2;

	public function onPostPlace() : void
	{
		parent::onPostPlace();
		RedstoneTiming::forget($this);
		$this->scheduleInversion();
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		$this->scheduleInversion();
	}

	public function onScheduledUpdate() : void
	{
		parent::onNearbyBlockChange();
		$world = $this->position->getWorld();
		$torch = $world->getBlock($this->position);
		if ($torch instanceof self && $torch->hasSameTypeId($this)) {
			$lit = $torch->shouldBeLit();
			if ($lit === $torch->isLit()) {
				return;
			}
			$timer = RedstoneTiming::at($torch);
			if ($lit && $timer->burnedOut()) {
				return;
			}
			$burnout = !$lit && $torch->powersOwnSupport() && $timer->recordFeedback();
			$world->setBlock($this->position, (clone $torch)->setLit($lit));
			$this->notifyConductor();
			if ($burnout) {
				$world->addSound($this->position, new FizzSound());
			}
		}
	}

	private function scheduleInversion() : void
	{
		$world = $this->position->getWorld();
		$torch = $world->getBlock($this->position);
		if ($torch instanceof self && $torch->hasSameTypeId($this) && $torch->isLit() !== $torch->shouldBeLit()) {
			if ($torch->isLit() || !RedstoneTiming::at($torch)->burnedOut()) {
				$world->scheduleDelayedBlockUpdate($this->position, self::INVERSION_DELAY_TICKS);
			}
		}
	}

	private function powersOwnSupport() : bool
	{
		// In Bedrock an external clock alone does not burn out the torch.
		$support = $this->getSide(Facing::opposite($this->getFacing()));
		$visited = [];
		foreach (Facing::ALL as $face) {
			$wire = $support->getSide($face);
			if ($wire instanceof NexlyRedstoneWire && Power::output($wire, Facing::opposite($face)) > 0
				&& $wire->receivesFrom($this, $visited)) {
				return true;
			}
		}
		return false;
	}

	private function shouldBeLit() : bool
	{
		return Power::input($this->getSide(Facing::opposite($this->getFacing()))) === 0;
	}
}
