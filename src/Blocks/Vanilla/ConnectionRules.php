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

use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\Types\ConnectionType;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Fence;
use pocketmine\block\utils\SupportType;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\CompoundTag;

/**
 * @internal Interpret a connection rule on the receiving face of the neighbour.
 */
final class ConnectionRules
{
	/** A missing rule leaves the decision to the connecting block's own family. */
	public static function accepts(Block $source, Block $neighbour, int $towards) : ?bool
	{
		$rule = BlockMappings::getInstance()->getStateComponent($neighbour, BlockComponentIds::CONNECTION_RULE);
		if (!$rule instanceof CompoundTag) {
			$rule = $neighbour instanceof TraitBlock ? $neighbour->getDefaultConnectionRule() : null;
			if ($rule === null) {
				return null;
			}
		}
		$allowed = match ($rule->getString("accepts_connections_from", ConnectionType::ALL)) {
			ConnectionType::ALL => true,
			ConnectionType::ONLY_FENCES => $source instanceof Fence && $source->getTypeId() !== BlockTypeIds::NETHER_BRICK_FENCE,
			default => false,
		};
		if (!$allowed) {
			return false;
		}
		$directions = $rule->getListTag("enabled_directions");
		if ($directions === null) {
			return true;
		}
		$receiving = Face::ALL[Facing::opposite($towards)];
		foreach ($directions as $direction) {
			if ($direction->getValue() === $receiving) {
				return true;
			}
		}
		return false;
	}

	public static function fullFace(Block $block, int $towards) : bool
	{
		// A generic block may deliberately provide stair or fence support
		// while retaining a full collision box.
		return $block->getSupportType(Facing::opposite($towards)) === SupportType::FULL
			|| (!$block instanceof TraitBlock && $block->isFullCube());
	}
}
