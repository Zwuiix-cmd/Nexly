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

namespace Nexly\Blocks\Components;

use Attribute;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Components\Types\RenderMethod;
use pocketmine\nbt\tag\CompoundTag;

/**
 * @since 1.21.60
 */
#[Attribute(Attribute::TARGET_CLASS)]
class ItemVisualBlockComponent extends BlockComponent
{
	public function __construct(
		protected GeometryBlockComponent|AsyncBlockComponent $geometry,
		protected MaterialInstancesBlockComponent|AsyncBlockComponent $material
	) {
	}

	/** A flat carried form uses the block atlas without replacing the item type. */
	public static function sprite(string $texture) : self
	{
		return new self(
			new GeometryBlockComponent(NexlyGeometry::CARRIED_SPRITE),
			new MaterialInstancesBlockComponent([
				new Material($texture, renderMethod: RenderMethod::ALPHA_TEST, ambientOcclusion: 0.0, faceDimming: false)
			])
		);
	}

	public function getName() : string
	{
		return BlockComponentIds::ITEM_VISUAL;
	}

	/**
	 * Returns the component in the correct NBT format supported by the client.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("geometryDescription", $this->geometry->toNBT())
			->setTag("materialInstancesDescription", $this->material->toNBT());
	}
}
