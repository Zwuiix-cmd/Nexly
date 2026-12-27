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
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\StringTag;
use function is_finite;
use function is_int;

class Material
{
	public function __construct(
		protected string $texture,
		protected string $target = Target::ALL,
		protected string $renderMethod = RenderMethod::OPAQUE,
		protected string $tintMethod = TintMethod::NONE,
		protected float  $ambientOcclusion = 1.0,
		protected bool   $faceDimming = true,
		protected bool   $isotropic = false,
		protected int|bool|null $packedBools = null,
		protected bool   $alphaMaskedTint = false,
	) {
		if (!is_finite($ambientOcclusion) || $ambientOcclusion < 0.0 || $ambientOcclusion > 10.0) {
			throw new InvalidArgumentException("Ambient occlusion must be between 0.0 and 10.0.");
		}
		if (is_int($packedBools) && ($packedBools < -128 || $packedBools > 127)) {
			throw new InvalidArgumentException("Packed material flags must fit a signed NBT byte.");
		}
	}

	public function getTexture() : string
	{
		return $this->texture;
	}

	public function withTexture(string $texture) : self
	{
		return new self(
			$texture,
			$this->target,
			$this->renderMethod,
			$this->tintMethod,
			$this->ambientOcclusion,
			$this->faceDimming,
			$this->isotropic,
			$this->packedBools,
			$this->alphaMaskedTint
		);
	}

	public function getTarget() : string
	{
		return $this->target;
	}

	/**
	 * Returns the material in the correct NBT format supported by the client.
	 */
	public function toNBT() : CompoundTag
	{
		$packedBools = $this->packedBools ??
			($this->faceDimming ? 1 : 0) |
			($this->isotropic ? 1 << 1 : 0) |
			($this->alphaMaskedTint ? 1 << 3 : 0);
		return CompoundTag::create()
			->setTag("ambient_occlusion", new FloatTag($this->ambientOcclusion))
			->setTag("packed_bools", new ByteTag($packedBools))
			->setTag("render_method", new StringTag($this->renderMethod))
			->setTag("texture", new StringTag($this->texture))
			->setTag("alpha_masked_tint", new ByteTag($this->alphaMaskedTint))
			->setTag("face_dimming", new ByteTag($this->faceDimming))
			->setTag("isotropic", new ByteTag($this->isotropic))
			->setTag("tint_method", new StringTag($this->tintMethod));
	}
}
