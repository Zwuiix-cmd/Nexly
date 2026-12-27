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

namespace Nexly\Blocks\Components\Types;

use InvalidArgumentException;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\utils\RegistryTrait;
use function is_finite;

/**
 * This doc-block is generated automatically, do not modify it manually.
 * This must be regenerated whenever registry members are added, removed or changed.
 * @see build/generate-registry-annotations.php
 * @generate-registry-docblock
 *
 * @method static BoxCollision SLAB()
 * @method static BoxCollision FENCE_GATE()
 * @method static BoxCollision MOBHEAD()
 * @method static BoxCollision LADDER()
 * @method static BoxCollision FARMLAND()
 * @method static BoxCollision FLOWER()
 */
class BoxCollision
{
	use RegistryTrait;

	protected static function setup() : void
	{
		self::_registryRegister("slab", new BoxCollision(new Vector3(-8, 4, -8), new Vector3(16, 8, 16)));
		self::_registryRegister("fence_gate", new BoxCollision(new Vector3(-8, 0, -2), new Vector3(16, 24, 4)));
		self::_registryRegister("mobhead", new BoxCollision(new Vector3(-4, 0, -4), new Vector3(8, 8, 8)));
		self::_registryRegister("ladder", new BoxCollision(new Vector3(-8, 0, 5), new Vector3(16, 16, 3)));
		self::_registryRegister("farmland", new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 15, 16)));
		self::_registryRegister("flower", new BoxCollision(new Vector3(-5.6, 0, -5.6), new Vector3(8.8, 9.6, 8.8)));
	}

	public static function checkInit() : void
	{
		if (self::$members === null) {
			self::$members = [];
			self::setup();
		}
	}

	public function __construct(
		protected Vector3 $origin,
		protected Vector3 $size,
	) {
	}

	public function getOrigin() : Vector3
	{
		return $this->origin;
	}

	public function setOrigin(Vector3 $origin) : void
	{
		$this->origin = $origin;
	}

	public function getSize() : Vector3
	{
		return $this->size;
	}

	public function setSize(Vector3 $size) : void
	{
		$this->size = $size;
	}

	/** Serializes a Bedrock collision box using block-local pixel coordinates. */
	public function toCollisionNBT() : CompoundTag
	{
		$minX = 8 + $this->origin->getX();
		$minY = $this->origin->getY();
		$minZ = 8 + $this->origin->getZ();
		$maxX = $minX + $this->size->getX();
		$maxY = $minY + $this->size->getY();
		$maxZ = $minZ + $this->size->getZ();

		foreach ([[$minX, $maxX, 16.0], [$minY, $maxY, 24.0], [$minZ, $maxZ, 16.0]] as [$min, $max, $limit]) {
			if (!is_finite($min) || !is_finite($max) || $min < 0 || $max > $limit || $min > $max) {
				throw new InvalidArgumentException("Collision box bounds must fit within [0, 16] x [0, 24] x [0, 16].");
			}
		}

		return CompoundTag::create()
			->setTag("minX", new FloatTag($minX))
			->setTag("minY", new FloatTag($minY))
			->setTag("minZ", new FloatTag($minZ))
			->setTag("maxX", new FloatTag($maxX))
			->setTag("maxY", new FloatTag($maxY))
			->setTag("maxZ", new FloatTag($maxZ));
	}

	/** Serializes a Bedrock selection box using its origin and size representation. */
	public function toSelectionNBT() : CompoundTag
	{
		$minX = $this->origin->getX();
		$minY = $this->origin->getY();
		$minZ = $this->origin->getZ();
		$maxX = $minX + $this->size->getX();
		$maxY = $minY + $this->size->getY();
		$maxZ = $minZ + $this->size->getZ();

		foreach ([[$minX, $maxX, -8.0, 8.0], [$minY, $maxY, 0.0, 16.0], [$minZ, $maxZ, -8.0, 8.0]] as [$min, $max, $lower, $upper]) {
			if (!is_finite($min) || !is_finite($max) || $min < $lower || $max > $upper || $min > $max) {
				throw new InvalidArgumentException("Selection box origin and size must fit within [-8, 0, -8] to [8, 16, 8].");
			}
		}

		return CompoundTag::create()
			->setTag("origin", new ListTag([
				new FloatTag($this->origin->getX()),
				new FloatTag($this->origin->getY()),
				new FloatTag($this->origin->getZ())
			], NBT::TAG_Float))
			->setTag("size", new ListTag([
				new FloatTag($this->size->getX()),
				new FloatTag($this->size->getY()),
				new FloatTag($this->size->getZ())
			], NBT::TAG_Float));
	}
}
BoxCollision::checkInit();
