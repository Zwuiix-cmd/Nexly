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

use pocketmine\block\Button;
use pocketmine\block\Lever;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * @mixin Lever|Button
 */
trait SwitchPower
{
	use NotifiesConductor;

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$changed = parent::onInteract($item, $face, $clickVector, $player, $returnedItems);
		if ($changed) {
			$this->notifyConductor();
		}
		return $changed;
	}

	public function onScheduledUpdate() : void
	{
		$wasPressed = $this instanceof Button && $this->isPressed();
		parent::onScheduledUpdate();
		if ($wasPressed && !$this->isPressed()) {
			$this->notifyConductor();
		}
	}
}
