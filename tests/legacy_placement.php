<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Traits\OpeningPowerProperty;
use Nexly\Blocks\Traits\PlacementProperty;
use Nexly\Blocks\Traits\TwoBlockPartProperty;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\block\utils\StairShape;
use pocketmine\block\utils\WoodMaterial;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\BlockStateNames as Names;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\format\io\GlobalBlockStateHandlers;

$prototypes = [
	'stairs' => VanillaBlocks::OAK_STAIRS(),
	'trapdoor' => VanillaBlocks::OAK_TRAPDOOR(),
	'slab' => VanillaBlocks::OAK_SLAB(),
	'door' => VanillaBlocks::OAK_DOOR(),
	'plant' => VanillaBlocks::ROSE_BUSH(),
];
$caseCount = 0;
$failures = [];
$baseBlocks = [];
foreach ($prototypes as $name => $prototype) {
	$builder = NexlyBlocks::register("nexlytest:legacy_$name", static function (int $id) use ($prototype) : Block {
		$args = [
			new BlockIdentifier($id, $prototype->getIdInfo()->getTileClass()),
			$prototype->getName(),
			new BlockTypeInfo($prototype->getBreakInfo(), $prototype->getTypeTags(), $prototype->getEnchantmentTags())
		];
		if ($prototype instanceof WoodMaterial) {
			$args[] = $prototype->getWoodType();
		}
		return new $prototype(...$args);
	}, addToCreative: false);
	$baseBlocks[$name] = $builder->paletteBlock("nexlytest:legacy_$name");
}

$serializer = GlobalBlockStateHandlers::getSerializer();
$deserializer = GlobalBlockStateHandlers::getDeserializer();
$check = static function (string $fixture, string $label, array $properties, ?Block $expected) use (&$caseCount, &$failures, $serializer, $deserializer) : void {
	++$caseCount;
	$data = BlockStateData::current("nexlytest:legacy_$fixture", $properties);
	try {
		$actual = $deserializer->deserialize($data);
		if ($expected === null) {
			$failures[] = "$fixture $label: accepted invalid state " . json_encode(array_map(static fn ($tag) => $tag->getValue(), $properties), JSON_THROW_ON_ERROR);
		} elseif ($actual !== $expected->getStateId()) {
			$failures[] = "$fixture $label: got state ID $actual, expected {$expected->getStateId()} from " . json_encode(array_map(static fn ($tag) => $tag->getValue(), $properties), JSON_THROW_ON_ERROR);
		} else {
			$canonical = $serializer->serializeBlock($expected);
			if ($deserializer->deserialize($canonical) !== $actual) {
				$failures[] = "$fixture $label: migrated state did not match the canonical round trip";
			}
		}
	} catch (BlockStateDeserializeException $exception) {
		if ($expected !== null) {
			$failures[] = "$fixture $label: {$exception->getMessage()}";
		}
	}
};

$facings = ['north' => Facing::NORTH, 'east' => Facing::EAST, 'south' => Facing::SOUTH, 'west' => Facing::WEST];
$doorDirections = ['north' => 'east', 'east' => 'south', 'south' => 'west', 'west' => 'north'];
$corners = [
	'none' => StairShape::STRAIGHT, 'inner_left' => StairShape::INNER_LEFT, 'inner_right' => StairShape::INNER_RIGHT,
	'outer_left' => StairShape::OUTER_LEFT, 'outer_right' => StairShape::OUTER_RIGHT
];
foreach ($facings as $cardinal => $facing) {
	foreach (['bottom' => false, 'top' => true] as $half => $top) {
		$legacyDirection = new IntTag(5 - $facing);
		$legacyHalf = new ByteTag((int) $top);
		foreach ($corners as $corner => $shape) {
			$expected = (clone $baseBlocks['stairs'])->setFacing($facing)->setUpsideDown($top)->setShape($shape);
			$check('stairs', "$cardinal $half $corner", [
				Names::DIRECTION => $legacyDirection,
				Names::UPSIDE_DOWN_BIT => $legacyHalf,
				Names::MC_CORNER => new StringTag($corner),
			], $expected);
		}
		foreach ([false, true] as $open) {
			$openBit = new ByteTag((int) $open);
			$expected = (clone $baseBlocks['trapdoor'])->setFacing($facing)->setTop($top)->setOpen($open);
			$check('trapdoor', "$cardinal $half open=" . (int) $open, [
				Names::DIRECTION => $legacyDirection,
				Names::UPSIDE_DOWN_BIT => $legacyHalf,
				Names::OPEN_BIT => $openBit,
			], $expected);
			foreach ([false, true] as $hingeRight) {
				$expected = (clone $baseBlocks['door'])->setFacing($facing)->setTop($top)->setOpen($open)->setHingeRight($hingeRight);
				$check('door', "$cardinal $half open=" . (int) $open . ' hinge=' . (int) $hingeRight, [
					Names::MC_CARDINAL_DIRECTION => new StringTag($doorDirections[$cardinal]),
					Names::UPPER_BLOCK_BIT => $legacyHalf,
					Names::OPEN_BIT => $openBit,
					Names::DOOR_HINGE_BIT => new ByteTag((int) $hingeRight),
				], $expected);
			}
		}
	}
}
foreach (['bottom' => SlabType::BOTTOM, 'top' => SlabType::TOP, 'double' => SlabType::DOUBLE] as $half => $type) {
	$check('slab', $half, [Names::MC_VERTICAL_HALF => new StringTag($half)], (clone $baseBlocks['slab'])->setSlabType($type));
}
foreach (['bottom', 'top'] as $half) {
	foreach ([false, true] as $double) {
		++$caseCount;
		$label = "slab $half double=" . (int) $double;
		$states = [Names::MC_VERTICAL_HALF => new StringTag($half), PlacementProperty::DOUBLE => new ByteTag((int) $double)];
		try {
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($deserializer->deserialize(BlockStateData::current('nexlytest:legacy_slab', $states)));
		} catch (BlockStateDeserializeException $exception) {
			$failures[] = "$label: {$exception->getMessage()}";
			continue;
		}

		$errors = [];
		$output = $serializer->serializeBlock($block)->getStates();
		foreach ($states as $key => $tag) {
			if (!isset($output[$key]) || !$tag->equals($output[$key])) {
				$errors[] = "serialized $key=" . var_export(isset($output[$key]) ? $output[$key]->getValue() : null, true) . ", expected " . var_export($tag->getValue(), true);
			}
		}
		$expectedType = $double ? SlabType::DOUBLE : ($half === 'top' ? SlabType::TOP : SlabType::BOTTOM);
		if (!$block instanceof Slab || $block->getSlabType() !== $expectedType) {
			$errors[] = "expected slab type {$expectedType->name}";
		}
		if ($double && $block->getCollisionBoxes() != [AxisAlignedBB::one()]) {
			$errors[] = 'collision is not a full cube';
		}
		$baseId = $baseBlocks['slab']->getStateId();
		$drops = $block->getDrops(VanillaItems::DIAMOND_AXE());
		if (count($drops) !== 1 || $drops[0]->getCount() !== ($double ? 2 : 1) || $drops[0]->getBlock()->getStateId() !== $baseId) {
			$errors[] = 'drops are not ' . ($double ? 2 : 1) . ' base slab(s)';
		}
		if ($block->asItem()->getBlock()->getStateId() !== $baseId) {
			$errors[] = 'item kept the height or double bits';
		}
		if ($errors !== []) {
			$failures[] = "$label: " . implode('; ', $errors);
		}
	}
}
foreach ([false, true] as $top) {
	$check('plant', $top ? 'top' : 'bottom', [
		Names::UPPER_BLOCK_BIT => new ByteTag((int) $top),
	], (clone $baseBlocks['plant'])->setTop($top));
}

foreach ([
	'stairs' => [Names::DIRECTION, Names::MC_CORNER, new StringTag('none')],
	'trapdoor' => [Names::DIRECTION, Names::OPEN_BIT, new ByteTag(0)],
] as $fixture => [$legacyFacingKey, $otherKey, $otherValue]) {
	$legacyFacing = new IntTag(5 - Facing::NORTH);
	$legacy = [
		$legacyFacingKey => $legacyFacing,
		Names::UPSIDE_DOWN_BIT => new ByteTag(1),
		$otherKey => $otherValue,
	];
	$check($fixture, 'out of range old direction', [$legacyFacingKey => new IntTag(4)] + $legacy, null);
	$check($fixture, 'out of range old half', [Names::UPSIDE_DOWN_BIT => new ByteTag(2)] + $legacy, null);
	$check($fixture, 'current and legacy facing both present', [Names::MC_CARDINAL_DIRECTION => new StringTag('south')] + $legacy, null);
	$check($fixture, 'malformed current facing with valid old direction', [Names::MC_CARDINAL_DIRECTION => new ByteTag(0)] + $legacy, null);
	$check($fixture, 'invalid current facing with valid old direction', [Names::MC_CARDINAL_DIRECTION => new StringTag('up')] + $legacy, null);
	$check($fixture, 'current and legacy half both present', [Names::MC_VERTICAL_HALF => new StringTag('bottom')] + $legacy, null);
	$check($fixture, 'malformed current half with valid old half', [Names::MC_VERTICAL_HALF => new IntTag(1)] + $legacy, null);
	$check($fixture, 'invalid current half with valid old half', [Names::MC_VERTICAL_HALF => new StringTag('double')] + $legacy, null);
}
$check('stairs', 'unknown corner', [
	Names::DIRECTION => new IntTag(5 - Facing::NORTH),
	Names::UPSIDE_DOWN_BIT => new ByteTag(0),
	Names::MC_CORNER => new StringTag('unknown'),
], null);
$check('trapdoor', 'invalid open bit', [
	Names::DIRECTION => new IntTag(5 - Facing::NORTH),
	Names::UPSIDE_DOWN_BIT => new ByteTag(0),
	Names::OPEN_BIT => new ByteTag(2),
], null);
$check('slab', 'invalid half', [Names::MC_VERTICAL_HALF => new StringTag('left')], null);
$check('slab', 'legacy double with a current flag false', [
	Names::MC_VERTICAL_HALF => new StringTag('double'), PlacementProperty::DOUBLE => new ByteTag(0),
], null);
$check('slab', 'legacy double with a current flag true', [
	Names::MC_VERTICAL_HALF => new StringTag('double'), PlacementProperty::DOUBLE => new ByteTag(1),
], null);
$check('slab', 'malformed current double flag', [
	Names::MC_VERTICAL_HALF => new StringTag('bottom'), PlacementProperty::DOUBLE => new StringTag('true'),
], null);
$doorState = [
	Names::MC_CARDINAL_DIRECTION => new StringTag('east'),
	Names::OPEN_BIT => new ByteTag(0),
	Names::DOOR_HINGE_BIT => new ByteTag(1),
];
foreach (['door', 'trapdoor'] as $fixture) {
	$old = clone $baseBlocks[$fixture];
	$old->setOpen(false);
	$old->setReceivingPower(false);
	$properties = $serializer->serializeBlock($old)->getStates();
	unset($properties[OpeningPowerProperty::NAME]);
	$check($fixture, 'missing previous power input', $properties, $old);
	$active = clone $old;
	$active->setReceivingPower(true);
	$check($fixture, 'closed under power', $properties + [OpeningPowerProperty::NAME => new ByteTag(1)], $active);
	$check($fixture, 'malformed power input', $properties + [OpeningPowerProperty::NAME => new StringTag('true')], null);
	$check($fixture, 'invalid power value', $properties + [OpeningPowerProperty::NAME => new ByteTag(2)], null);
}
foreach (['door' => $doorState, 'plant' => []] as $fixture => $otherProperties) {
	$check($fixture, 'out of range old part', [Names::UPPER_BLOCK_BIT => new ByteTag(2)] + $otherProperties, null);
	$check($fixture, 'current and legacy part both present', [
		TwoBlockPartProperty::NAME => new IntTag(0), Names::UPPER_BLOCK_BIT => new ByteTag(1),
	] + $otherProperties, null);
	$check($fixture, 'malformed current part with valid old part', [
		TwoBlockPartProperty::NAME => new StringTag('top'), Names::UPPER_BLOCK_BIT => new ByteTag(1),
	] + $otherProperties, null);
	$check($fixture, 'invalid current part with valid old part', [
		TwoBlockPartProperty::NAME => new IntTag(2), Names::UPPER_BLOCK_BIT => new ByteTag(1),
	] + $otherProperties, null);
}

foreach ($failures as $failure) {
	fwrite(STDERR, "FAIL $failure\n");
}
printf("%d/%d legacy placement cases passed\n", $caseCount - count($failures), $caseCount);
exit($failures === [] ? 0 : 1);

