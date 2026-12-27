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

use Nexly\Blocks\Redstone\Power;
use pocketmine\block\Door;
use pocketmine\block\Trapdoor;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\world\sound\DoorSound;

/**
 * @mixin Door|Trapdoor
 */
trait OpeningPower
{
	private bool $receivingPower = false;

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		parent::describeBlockOnlyState($w);
		// An iron leaf has no independent manual state.
		if ($this instanceof ManualOpening) {
			$w->bool($this->receivingPower);
		}
	}

	public function isReceivingPower() : bool
	{
		return $this instanceof ManualOpening ? $this->receivingPower : $this->isOpen();
	}

	public function setReceivingPower(bool $receivingPower) : void
	{
		$this->receivingPower = $receivingPower;
	}

	public function onPostPlace() : void
	{
		parent::onPostPlace();
		$this->updateOpening();
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		if ($this->position->getWorld()->getBlock($this->position)->hasSameTypeId($this)) {
			$this->updateOpening();
		}
	}

	private function updateOpening() : void
	{
		$world = $this->position->getWorld();
		$current = $world->getBlock($this->position);
		if (!$current->hasSameTypeId($this)) {
			return;
		}
		$parts = $current->getAffectedBlocks();
		$powered = false;
		foreach ($parts as $part) {
			if (Power::input($part) > 0) {
				$powered = true;
				break;
			}
		}
		// Manual interaction must survive unrelated neighbour changes, even while powered.
		if ($current->isReceivingPower() === $powered) {
			return;
		}
		$playSound = $current->isOpen() !== $powered;
		foreach ($parts as $part) {
			$part->setReceivingPower($powered);
			$part->setOpen($powered);
			$world->setBlock($part->getPosition(), $part);
		}
		if ($playSound) {
			$world->addSound($this->position, new DoorSound());
		}
	}
}
