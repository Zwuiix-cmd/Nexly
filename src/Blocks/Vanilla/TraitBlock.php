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

use InvalidArgumentException;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\SupportShape;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TwoBlockPartProperty;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;
use pocketmine\block\Stair;
use pocketmine\block\utils\SupportType;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use function array_reverse;
use function array_search;
use function count;
use function floor;
use function in_array;
use function intdiv;

/**
 * Runtime for ordinary solid blocks whose entire state is supplied by traits.
 */
final class TraitBlock extends Opaque
{
	private const PART = TwoBlockPartProperty::NAME;
	private const CARDINAL = "minecraft:cardinal_direction";
	private const HALF = "minecraft:vertical_half";
	private const CORNER = "minecraft:corner";

	/** @var array<string, list<bool|int|string>> */
	private array $domain = [];
	/** @var array<string, bool|int|string> */
	private array $values = [];
	private int $states = 1;
	private int $rotation = 0;
	private int $parts = 1;
	private int $axis = Facing::UP;
	/** @var list<CompoundTag> */
	private array $cornerTargets = [];

	/** @param list<BlockTrait> $traits */
	public function __construct(Opaque $base, array $traits, private ?CompoundTag $connectionRule = null, private ?CompoundTag $placementFilter = null)
	{
		foreach ($traits as $trait) {
			if ($trait->getId() === TraitId::PLACEMENT_DIRECTION) {
				$this->rotation = (int) $trait->getRotationOffset();
				foreach ($trait->getBlocksToCornerWith() as $target) {
					$this->cornerTargets[] = $target->toNBT();
				}
			} elseif ($trait->getId() === TraitId::MULTI_BLOCK) {
				$this->parts = $trait->getMultiBlockParts() ?? 2;
				$this->axis = array_search($trait->getMultiBlockDirection(), Face::ALL, true);
			}
			$this->domain += $trait->getProvidedStateValues();
		}
		foreach ($this->domain as $name => $values) {
			$this->states *= count($values);
			$this->values[$name] = $values[0];
		}
		if ($this->states > (1 << Block::INTERNAL_STATE_DATA_BITS)) {
			throw new InvalidArgumentException("Invalid number of trait states for PocketMine: " . $this->states);
		}
		parent::__construct($base->getIdInfo(), $base->getName(), new BlockTypeInfo(
			$base->getBreakInfo(), $base->getTypeTags(), $base->getEnchantmentTags()
		));
	}

	/** @return array<string, bool|int|string> */
	public function getTraitStates() : array
	{
		return $this->values;
	}

	public function setTraitState(string $name, bool|int|string $value) : void
	{
		if (!in_array($value, $this->domain[$name] ?? [], true)) {
			throw new InvalidArgumentException("Invalid value for trait state '$name'");
		}
		$this->values[$name] = $value;
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		if ($this->states === 1) {
			return;
		}
		// Pack non-binary domains together, so no bit patterns are lost between fields.
		$ordinal = 0;
		foreach ($this->domain as $name => $options) {
			$ordinal = $ordinal * count($options) + array_search($this->values[$name], $options, true);
		}
		$w->boundedIntAuto(0, $this->states - 1, $ordinal);
		foreach (array_reverse($this->domain, true) as $name => $options) {
			$this->values[$name] = $options[$ordinal % count($options)];
			$ordinal = intdiv($ordinal, count($options));
		}
	}

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool
	{
		$facing = $player?->getHorizontalFacing() ?? Facing::NORTH;
		for ($angle = 0; $angle < $this->rotation; $angle += 90) {
			$facing = Facing::rotateY($facing, false);
		}
		foreach ($this->values as $name => $current) {
			$this->values[$name] = match ($name) {
				self::CARDINAL => Face::ALL[$facing],
				"minecraft:facing_direction" => self::lookDirection($player?->getLocation()->pitch ?? 0.0, $facing),
				"minecraft:sixteen_way_rotation" => ((int) floor((($player?->getLocation()->yaw ?? 180.0) - $this->rotation) / 22.5 + 0.5)) & 15,
				"minecraft:block_face" => Face::ALL[$face],
				self::HALF => $face === Facing::DOWN || ($face !== Facing::UP && $clickVector->y > 0.5) ? "top" : "bottom",
				default => $current,
			};
		}
		$this->resolveNeighbours();
		// Click height, rotation and neighbouring blocks can all select a
		// permutation. Evaluate the resulting state before writing to the transaction.
		$filter = $this->activePlacementFilter();
		if ($filter !== null && !self::mayAttach($filter, $face, $blockClicked)) {
			return false;
		}
		if ($this->parts === 1) {
			return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
		}

		$positions = $this->partPositions();
		if ($positions === null) {
			return false;
		}
		foreach ($positions as $position) {
			if (!$tx->fetchBlock($position)->canBeReplaced()) {
				return false;
			}
		}
		foreach ($positions as $index => $position) {
			$state = clone $this;
			$state->values[self::PART] = $index;
			$state->position($this->position->getWorld(), $position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
			$tx->addBlock($position, $state);
		}
		return true;
	}

	private static function lookDirection(float $pitch, int $facing) : string
	{
		return $pitch > 45 ? Face::DOWN : ($pitch < -45 ? Face::UP : Face::ALL[$facing]);
	}

	private function axis() : int
	{
		if (in_array($this->axis, Facing::HORIZONTAL, true) && isset($this->values[self::CARDINAL])) {
			return array_search($this->values[self::CARDINAL], Face::ALL, true);
		}
		return $this->axis;
	}

	/** @return list<Vector3>|null Null means some of the structure cannot be inspected safely. */
	private function partPositions() : ?array
	{
		$world = $this->position->getWorld();
		$axis = $this->axis();
		$origin = $this->position->getSide(Facing::opposite($axis), $this->values[self::PART]);
		$positions = [];
		for ($i = 0; $i < $this->parts; ++$i) {
			$p = $origin->getSide($axis, $i);
			if (!$world->isInWorld($p->getFloorX(), $p->getFloorY(), $p->getFloorZ())
				|| !$world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)) {
				return null;
			}
			$positions[] = $p;
		}
		return $positions;
	}

	public function getPartCount() : int
	{
		return $this->parts;
	}

	public function getAffectedBlocks() : array
	{
		if ($this->parts === 1) {
			return [$this];
		}
		$blocks = [$this];
		foreach ($this->partPositions() ?? [] as $i => $p) {
			if ($i === $this->values[self::PART]) {
				continue;
			}
			$other = $this->position->getWorld()->getBlock($p);
			$expected = $this->values;
			$expected[self::PART] = $i;
			if ($other instanceof self && $this->hasSameTypeId($other) && $other->values === $expected) {
				$blocks[] = $other;
			}
		}
		return $blocks;
	}

	public function getDrops(Item $item) : array
	{
		return ($this->values[self::PART] ?? 0) === 0 ? parent::getDrops($item) : [];
	}

	public function onNearbyBlockChange() : void
	{
		$world = $this->position->getWorld();
		if ($this->parts > 1) {
			if ($this->partPositions() === null) {
				return;
			}
			if (count($this->getAffectedBlocks()) !== $this->parts) {
				$world->useBreakOn($this->position);
				return;
			}
		}
		$previous = $this->values;
		$this->resolveNeighbours();
		$filter = $this->activePlacementFilter();
		if ($filter !== null && ($this->values[self::PART] ?? 0) === 0) {
			$faces = isset($this->values["minecraft:block_face"]) ? [array_search($this->values["minecraft:block_face"], Face::ALL, true)] : Facing::ALL;
			$supported = false;
			foreach ($faces as $face) {
				$block = $this->getSide(Facing::opposite($face));
				if (!$block->canBeReplaced() && self::mayAttach($filter, $face, $block)) {
					$supported = true;
					break;
				}
			}
			if (!$supported) {
				$world->useBreakOn($this->position);
				return;
			}
		}
		if ($previous !== $this->values) {
			$world->setBlock($this->position, $this, false);
		}
	}

	private function resolveNeighbours() : void
	{
		if (isset($this->values["minecraft:connection_north"])) {
			foreach (Facing::HORIZONTAL as $face) {
				$other = $this->getSide($face);
				$this->values["minecraft:connection_" . Face::ALL[$face]] = ConnectionRules::accepts($this, $other, $face)
					?? ConnectionRules::fullFace($other, $face);
			}
		}
		if (isset($this->values[self::CORNER])) {
			$this->values[self::CORNER] = $this->resolveCorner();
		}
	}

	/** @internal Fallback for manually constructed prototypes outside the palette. */
	public function getDefaultConnectionRule() : ?CompoundTag
	{
		return $this->connectionRule;
	}

	public function getSupportType(int $facing) : SupportType
	{
		$component = BlockMappings::getInstance()->getStateComponent($this, BlockComponentIds::SUPPORT);
		if (!$component instanceof CompoundTag) {
			return parent::getSupportType($facing);
		}
		if ($component->getString("shape") === SupportShape::FENCE) {
			return Facing::axis($facing) === Axis::Y ? SupportType::CENTER : SupportType::NONE;
		}

		$direction = $this->values[self::CARDINAL] ?? $this->values["minecraft:facing_direction"] ?? null;
		$half = $this->values[self::HALF] ?? null;
		if ($half === null || $direction === null) {
			return SupportType::NONE;
		}
		if ($facing === ($half === "top" ? Facing::UP : Facing::DOWN)) {
			return SupportType::FULL;
		}
		$forward = array_search($direction, Face::ALL, true);
		if ($forward === false || Facing::axis($forward) === Axis::Y) {
			return SupportType::NONE;
		}
		$corner = $this->values[self::CORNER] ?? "none";
		$full = ($facing === $forward && $corner !== "outer_left" && $corner !== "outer_right")
			|| ($corner === "inner_left" && $facing === Facing::rotateY($forward, false))
			|| ($corner === "inner_right" && $facing === Facing::rotateY($forward, true));
		return $full ? SupportType::FULL : SupportType::NONE;
	}

	private function resolveCorner() : string
	{
		$forward = array_search($this->values[self::CARDINAL], Face::ALL, true);
		foreach ([$forward => "outer", Facing::opposite($forward) => "inner"] as $face => $corner) {
			$other = $this->getSide($face);
			if (!$this->hasSameTypeId($other) && !self::matchesAny($this->cornerTargets, $other)) {
				continue;
			}
			if ($other instanceof Stair) {
				$direction = $other->getFacing();
				$half = $other->isUpsideDown() ? "top" : "bottom";
			} elseif ($other instanceof self && isset($other->values[self::CARDINAL])) {
				$direction = array_search($other->values[self::CARDINAL], Face::ALL, true);
				$half = $other->values[self::HALF] ?? "bottom";
			} else {
				continue;
			}
			if (($this->values[self::HALF] ?? "bottom") === $half && Facing::axis($forward) !== Facing::axis($direction)) {
				return $corner . ($direction === Facing::rotateY($forward, true) ? "_right" : "_left");
			}
		}
		return "none";
	}

	private function activePlacementFilter() : ?CompoundTag
	{
		$value = BlockMappings::getInstance()->getStateComponent($this, BlockComponentIds::PLACEMENT_FILTER);
		return $value instanceof CompoundTag ? $value : $this->placementFilter;
	}

	private static function mayAttach(CompoundTag $filter, int $face, Block $block) : bool
	{
		foreach ($filter->getListTag("conditions") as $condition) {
			$filters = $condition->getListTag("block_filters");
			if (($condition->getByte("allowed_faces") & (1 << $face)) !== 0 && ($filters === null || self::matchesAny($filters, $block))) {
				return true;
			}
		}
		return false;
	}

	/** @param iterable<CompoundTag> $filters */
	private static function matchesAny(iterable $filters, Block $block) : bool
	{
		$data = null;
		foreach ($filters as $filter) {
			$data ??= GlobalBlockStateHandlers::getSerializer()->serializeBlock($block);
			if ($filter->getString("name", $data->getName()) !== $data->getName()) {
				continue;
			}
			foreach ($filter->getCompoundTag("states") ?? [] as $name => $tag) {
				if (!$data->getState($name)?->equals($tag)) {
					continue 2;
				}
			}
			$tags = $filter->getTag("tags");
			if ($tags !== null && (!$tags instanceof StringTag || !BlockTagExpression::matches($tags->getValue(), $block, $data->getName()))) {
				continue;
			}
			return true;
		}
		return false;
	}
}
