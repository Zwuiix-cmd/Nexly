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

namespace Nexly\Items\Components\DataDriven;

use Attribute;
use Nexly\Blocks\Components\Types\NbtDescriptor;
use pocketmine\block\Block;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use function array_map;
use function count;
use function is_string;

/**
 * @since 1.21.50
 */
#[Attribute(Attribute::TARGET_CLASS)]
class BlockPlacerItemComponent extends DataDrivenItemComponent
{
	/**
	 * @param bool $replaceBlockItem Requires format version 1.21.60 or later.
	 * @param bool $alignedPlacement Requires format version 1.26.10 or later.
	 */
	public function __construct(
		protected string $block,
		protected array $useOn = [],
		protected bool $canUseBlockAsIcon = false,
		protected bool $replaceBlockItem = false,
		protected bool $alignedPlacement = false
	) {
		if (count($useOn) > 256) {
			throw new \InvalidArgumentException("Block placer use_on supports at most 256 descriptors.");
		}
		foreach ($this->useOn as $k => $useOn) {
			if (is_string($useOn)) {
				$this->useOn[$k] = new NbtDescriptor($useOn);
			} elseif (!$useOn instanceof NbtDescriptor) {
				throw new \InvalidArgumentException("Block placer use_on entries must be strings or NbtDescriptor values.");
			}
		}
	}

	public static function make(Block $block, array $useOn = [], bool $canUseBlockAsIcon = false, bool $replaceBlockItem = false, bool $alignedPlacement = false) : self
	{
		return new self(
			GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName(),
			array_map(fn (Block $b) => GlobalBlockStateHandlers::getSerializer()->serialize($b->getStateId())->getName(), $useOn),
			$canUseBlockAsIcon,
			$replaceBlockItem,
			$alignedPlacement
		);
	}

	/**
	 * Create a BlockPlacerItemComponent from a Block instance.
	 *
	 * @return $this
	 */
	public static function from(Block $block, Block ...$useOn) : self
	{
		return new self(
			GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName(),
			array_map(fn (Block $b) => GlobalBlockStateHandlers::getSerializer()->serialize($b->getStateId())->getName(), $useOn)
		);
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::BLOCK_PLACER->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("block", new StringTag($this->block))
			->setTag("use_on", new ListTag(array_map(fn (NbtDescriptor $block) : CompoundTag => $block->toNBT(), $this->useOn), NBT::TAG_Compound))
			->setTag("canUseBlockAsIcon", new ByteTag($this->canUseBlockAsIcon))
			->setTag("replaceBlockItem", new ByteTag($this->replaceBlockItem))
			->setTag("alignedPlacement", new ByteTag($this->alignedPlacement));
	}
}
