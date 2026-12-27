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

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\LiquidDetectionComponent;
use Nexly\Blocks\Components\Types\LiquidRule;
use Nexly\Blocks\Components\Types\LiquidTouchAction;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\Campfire;
use pocketmine\block\Liquid;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\block\Water;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\sound\FireExtinguishSound;
use WeakMap;

final class WaterCompatibility
{
	/** @var array<int, array{contain:bool, flow:bool, stops:int, action:string}> */
	private static array $overrides = [];

	/** @var WeakMap<CompoundTag, array{contain:bool, flow:bool, stops:int, action:string}>|null */
	private static ?WeakMap $rules = null;

	/** @return array{contain:bool, flow:bool, stops:int, action:string} */
	private static function decode(CompoundTag $component) : array
	{
		foreach ($component->getListTag("detectionRules") ?? [] as $rule) {
			// Bedrock uses the first rule for each liquid type.
			if ($rule->getString("liquidType", "water") === "water") {
				$contain = (bool) $rule->getByte("canContainLiquid", 0);
				$action = $rule->getString("onLiquidTouches", LiquidTouchAction::BLOCKING);
				return [
					'action' => $action,
					'contain' => $contain,
					'flow' => $contain && $action === LiquidTouchAction::NO_REACTION,
					'stops' => $rule->getByte("stopsLiquidFromDirection", 0),
				];
			}
		}
		return ['contain' => false, 'flow' => false, 'stops' => 0, 'action' => LiquidTouchAction::BLOCKING];
	}

	/** @return array{contain:bool, flow:bool, stops:int, action:string}|null */
	private static function settings(Block $block) : ?array
	{
		if ($block instanceof Air || $block instanceof Liquid) {
			return null;
		}
		$component = BlockMappings::getInstance()->getStateComponent($block, BlockComponentIds::LIQUID_DETECTION);
		if (!$component instanceof CompoundTag) {
			return self::$overrides[$block->getTypeId()] ?? null;
		}
		self::$rules ??= new WeakMap();
		return self::$rules[$component] ??= self::decode($component);
	}

	/** @return array{contain:bool, flow:bool, stops:int, action:string}|null */
	private static function entrySettings(Block $block) : ?array
	{
		$current = self::settings($block);
		if ($current !== null && $block instanceof Campfire && $block->isLit()) {
			// A successful transfer extinguishes the fire. Check its resulting state
			// before consuming a bucket, firing a spread event or updating the layer.
			$after = self::settings((clone $block)->setLit(false));
			if ($after !== null) {
				$current['contain'] = $current['contain'] && $after['contain'];
				$current['flow'] = $current['flow'] && $after['flow'];
				$current['stops'] |= $after['stops'];
			}
		}
		return $current;
	}

	public static function canContain(Block $block) : bool
	{
		return $block instanceof Waterloggable && (self::entrySettings($block)['contain']
			?? (!$block instanceof Slab || $block->getSlabType() !== SlabType::DOUBLE));
	}

	public static function hasExplicitWaterOverride(int $typeId) : bool
	{
		return isset(self::$overrides[$typeId]);
	}

	/** @deprecated Base rule only. Use canContain() with the actual block state. */
	public static function allowsWater(int $typeId) : bool
	{
		return self::$overrides[$typeId]['contain'] ?? true;
	}

	public static function flowAction(Block $block) : ?string
	{
		return self::settings($block)['action'] ?? null;
	}

	public static function stopsFlow(Block $block, int $face) : bool
	{
		return $block instanceof Waterloggable && ((self::settings($block)['stops'] ?? 0) & (1 << $face)) !== 0;
	}

	public static function allowsFlow(Block $block) : bool
	{
		return $block instanceof Waterloggable && (self::entrySettings($block)['flow'] ?? false);
	}

	public static function acceptsFlow(Block $block, int $face) : bool
	{
		$settings = self::entrySettings($block);
		return $block instanceof Waterloggable && $settings !== null && $settings['flow'] && ($settings['stops'] & (1 << $face)) === 0;
	}

	public static function apply(BlockBuilder $builder, Block $block) : void
	{
		$explicit = $builder->getComponent(BlockComponentIds::LIQUID_DETECTION);
		if ($block instanceof Waterloggable && $explicit !== null) {
			self::$overrides[$block->getTypeId()] = self::decode($explicit->toNBT());
		}
		if ($block instanceof Liquid || $explicit !== null) {
			return;
		}

		if ($block instanceof Waterloggable) {
			$builder->addComponent(new LiquidDetectionComponent([
				new LiquidRule(canContainLiquid: true, onLiquidTouches: LiquidTouchAction::BLOCKING)
			]));
			return;
		}

		// Native liquid spread either breaks and replaces the primary block, or is blocked by it.
		$reaction = $block->canBeFlowedInto() ? LiquidTouchAction::POPPED : LiquidTouchAction::BLOCKING;
		$builder->addComponent(new LiquidDetectionComponent([
			new LiquidRule(canContainLiquid: false, onLiquidTouches: $reaction)
		]));
	}

	/** Extend the native effect to a real Water block with a custom type ID. */
	public static function extinguishCampfire(Campfire $campfire) : void
	{
		if (!$campfire->isLit() || !($campfire->getSide(Facing::UP) instanceof Water)) {
			return;
		}

		$position = $campfire->getPosition();
		$world = $position->getWorld();
		$world->setBlock($position, (clone $campfire)->setLit(false));
		$world->addSound($position, new FireExtinguishSound());
	}
}
