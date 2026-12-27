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

use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Water;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use pocketmine\world\Position;

/**
 * Access Bedrock's extra block layer without replacing the primary block or its tile.
 */
final class WaterLayer
{
	private static function loadedChunk(Position $pos) : ?Chunk
	{
		if (!$pos->isValid()) {
			return null;
		}
		$world = $pos->getWorld();
		$x = $pos->getFloorX();
		$z = $pos->getFloorZ();
		if (!$world->isInWorld($x, $pos->getFloorY(), $z)) {
			return null;
		}
		return $world->getChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE);
	}

	public static function get(Position $pos) : ?Water
	{
		$chunk = self::loadedChunk($pos);
		if ($chunk === null) {
			return null;
		}
		$sub = $chunk->getSubChunk($pos->getFloorY() >> SubChunk::COORD_BIT_SIZE);
		$layer = $sub->getBlockLayers()[UpdateBlockPacket::DATA_LAYER_LIQUID] ?? null;
		$id = $layer?->get($pos->getFloorX() & 15, $pos->getFloorY() & 15, $pos->getFloorZ() & 15);
		if ($id === null || $id === $sub->getEmptyBlockId()) {
			return null;
		}
		$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($id);
		if (!$block instanceof Water) {
			return null;
		}
		$block->position($pos->getWorld(), $pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		return $block;
	}

	public static function set(Position $pos, ?Water $water) : bool
	{
		$chunk = self::loadedChunk($pos);
		if ($chunk === null) {
			return false;
		}
		$world = $pos->getWorld();
		$x = $pos->getFloorX();
		$y = $pos->getFloorY();
		$z = $pos->getFloorZ();
		$cx = $x >> Chunk::COORD_BIT_SIZE;
		$cz = $z >> Chunk::COORD_BIT_SIZE;
		$sy = $y >> SubChunk::COORD_BIT_SIZE;
		if ($world->isChunkLocked($cx, $cz) || $chunk->getBlockStateId($x & 15, $y, $z & 15) === Block::EMPTY_STATE_ID) {
			return false;
		}
		$sub = $chunk->getSubChunk($sy);
		$layers = $sub->getBlockLayers();
		$layer = $layers[UpdateBlockPacket::DATA_LAYER_LIQUID] ?? null;
		$empty = $sub->getEmptyBlockId();
		$old = $layer?->get($x & 15, $y & 15, $z & 15) ?? $empty;
		$new = $water?->getStateId() ?? $empty;
		if ($old === $new || ($old !== $empty && self::get($pos) === null)) {
			return false;
		}
		$packet = UpdateBlockPacket::create(
			BlockPosition::fromVector3($pos),
			TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($new),
			UpdateBlockPacket::FLAG_NETWORK, UpdateBlockPacket::DATA_LAYER_LIQUID
		);
		if ($layer === null) {
			$layers[UpdateBlockPacket::DATA_LAYER_LIQUID] = $layer = new PalettedBlockArray($empty);
			$chunk->setSubChunk($sy, new SubChunk($empty, $layers, $sub->getBiomeArray(), $sub->getBlockSkyLightArray(), $sub->getBlockLightArray()));
		}
		$layer->set($x & 15, $y & 15, $z & 15, $new);
		$chunk->setTerrainDirtyFlag(Chunk::DIRTY_FLAG_BLOCKS, true);
		foreach ($world->getChunkListeners($cx, $cz) as $listener) {
			$listener->onBlockChanged($pos);
		}
		$world->broadcastPacketToViewers($pos, $packet);
		return true;
	}
}
