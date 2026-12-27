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
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Campfire;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Water;
use pocketmine\entity\Entity;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\item\Bucket;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\item\Item;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\LiquidBucket;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\format\Chunk;
use pocketmine\world\sound\FireExtinguishSound;

/**
 * @mixin Block
 */
trait Waterlogging
{
	public function hasEntityCollision() : bool
	{
		return parent::hasEntityCollision() || WaterLayer::get($this->position) !== null;
	}

	public function onEntityInside(Entity $entity) : bool
	{
		// In water the liquid handles fire and fall distance, including for campfires.
		$water = WaterLayer::get($this->position);
		return $water?->onEntityInside($entity) ?? parent::onEntityInside($entity);
	}

	public function addVelocityToEntity(Entity $entity) : ?Vector3
	{
		$water = WaterLayer::get($this->position);
		return $water !== null ? $water->addVelocityToEntity($entity) : parent::addVelocityToEntity($entity);
	}

	public function writeStateToWorld() : void
	{
		$world = $this->position->getWorld();
		$x = $this->position->getFloorX();
		$y = $this->position->getFloorY();
		$z = $this->position->getFloorZ();
		$chunk = $world->getChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE);
		$previous = $chunk !== null ? RuntimeBlockStateRegistry::getInstance()->fromStateId(
			$chunk->getBlockStateId($x & Chunk::COORD_MASK, $y, $z & Chunk::COORD_MASK)
		) : null;
		$water = $previous instanceof Water ? $previous : WaterLayer::get($this->position);
		$allowed = $water !== null && WaterCompatibility::canContain($this)
			&& ($water->isSource() || WaterCompatibility::allowsFlow($this));
		if ($allowed && $this instanceof Campfire && $this->isLit()) {
			$this->setLit(false);
		}
		parent::writeStateToWorld();
		if ($water !== null && (!$allowed || $previous instanceof Water)) {
			WaterLayer::set($this->position, $allowed ? $water : null);
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$water = WaterLayer::get($this->position);
		if ($water === null) {
			return parent::onBreak($item, $player, $returnedItems);
		}
		if (!WaterLayer::set($this->position, null)) {
			return false;
		}
		if (!parent::onBreak($item, $player, $returnedItems)) {
			WaterLayer::set($this->position, $water);
			return false;
		}
		$world = $this->position->getWorld();
		if ($world->getBlock($this->position)->getTypeId() === BlockTypeIds::AIR) {
			$world->setBlock($this->position, $water);
		}
		return true;
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if ($player !== null && ($item instanceof Bucket || $item instanceof LiquidBucket) && WaterCompatibility::canContain($this)) {
			$water = WaterLayer::get($this->position);
			$fill = $item instanceof Bucket && $water?->isSource() === true;
			$empty = $item instanceof LiquidBucket && $item->getLiquid() instanceof Water && $water === null;
			if ($fill || $empty) {
				$event = $fill
					? new PlayerBucketFillEvent($player, $this, $face, $item, VanillaItems::WATER_BUCKET())
					: new PlayerBucketEmptyEvent($player, $this, $face, $item, VanillaItems::BUCKET());
				$event->call();
				$world = $this->position->getWorld();
				if ($event->isCancelled() || !$world->getBlock($this->position)->isSameState($this)
					|| WaterLayer::get($this->position)?->getStateId() !== $water?->getStateId()
					|| !WaterLayer::set($this->position, $fill ? null : VanillaBlocks::WATER())) {
					return true;
				}
				$world->notifyNeighbourBlockUpdate($this->position);
				$item->pop();
				$returnedItems[] = $event->getItem();
				$world->addSound($this->position, $fill ? $water->getBucketFillSound() : VanillaBlocks::WATER()->getBucketEmptySound());
				if ($empty && $this instanceof Campfire && $this->isLit()) {
					$world->setBlock($this->position, (clone $this)->setLit(false));
					$world->addSound($this->position, new FireExtinguishSound());
				}
				return true;
			}
		}
		if ($this instanceof Campfire && $item instanceof LiquidBucket && $item->getLiquid() instanceof Water) {
			return false;
		}
		if ($this instanceof Campfire && !$this->isLit() && WaterLayer::get($this->position) !== null
			&& ($item->getTypeId() === ItemTypeIds::FIRE_CHARGE || $item->getTypeId() === ItemTypeIds::FLINT_AND_STEEL
				|| $item->hasEnchantment(VanillaEnchantments::FIRE_ASPECT()))) {
			// The item can still act on the adjacent cell. Never ignite a submerged campfire.
			return false;
		}
		if ($this instanceof IronDoor || $this instanceof IronTrapdoor) {
			return false;
		}
		return parent::onInteract($item, $face, $clickVector, $player, $returnedItems);
	}
}
