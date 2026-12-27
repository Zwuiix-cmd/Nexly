<?php

declare(strict_types=1);

require __DIR__ . '/mapper_regression.php';

use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Blocks\Traits\TraitStateId;
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\Types\NWayVisualRotation;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\utils\WoodType;
use pocketmine\block\VanillaBlocks;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\item\StringToItemParser;

$traits = [
	new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CARDINAL_DIRECTION), 270),
	new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::FACING_DIRECTION)),
	new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::SIXTEEN_WAY_ROTATION)),
	new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CORNER_AND_CARDINAL_DIRECTION)),
	new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState(TraitStateId::VERTICAL_HALF, TraitStateId::BLOCK_FACE)),
	new BlockTrait(TraitId::CONNECTION, new TraitState(TraitStateId::CARDINAL_CONNECTIONS)),
	new BlockTrait(TraitId::MULTI_BLOCK, new TraitState(TraitStateId::MULTI_BLOCK_PART), multiBlockDirection: "up", multiBlockParts: 4)
];
foreach($traits as $trait){
	$tag = $trait->toNBT();
	$roundTrip = BlockTrait::fromNBT($trait->getId(), $tag);
	if(!$roundTrip->toNBT()->equals($tag) || $trait->getProvidedStateValues() !== $roundTrip->getProvidedStateValues()){
		throw new RuntimeException("Trait round trip failed for " . $trait->getId());
	}
}
foreach([
	static fn() => new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CARDINAL_DIRECTION), 45),
	static fn() => new BlockTrait(TraitId::CONNECTION, new TraitState(TraitStateId::CARDINAL_CONNECTIONS), 90),
	static fn() => new BlockTrait(TraitId::CONNECTION, new TraitState(TraitStateId::BLOCK_FACE)),
	static fn() => new BlockTrait(TraitId::MULTI_BLOCK, new TraitState(TraitStateId::MULTI_BLOCK_PART), multiBlockParts: 5)
] as $factory){
	try{ $factory(); }catch(InvalidArgumentException){ continue; }
	throw new RuntimeException("Invalid block trait accepted");
}
$rotation = new NWayVisualRotation(['y' => 'minecraft:sixteen_way_rotation']);
if(!(new GeometryBlockComponent(nWayVisualRotation: $rotation))->toNBT()->getCompoundTag('n_way_visual_rotation')->equals($rotation->toNBT())){
	throw new RuntimeException("Lost visual rotation");
}
echo "OK   7 trait round trips, 4 rejected definitions and N-way rotation\n";

$parser = StringToItemParser::getInstance();
$vanilla = $parser->parse('anvil');
$factories = ['ANVIL','IRON_DOOR','IRON_TRAPDOOR','COPPER_DOOR','COPPER_TRAPDOOR','COPPER_LANTERN','DYED_CANDLE','SOUL_TORCH','COPPER_TORCH','SOUL_LANTERN','SOUL_CAMPFIRE'];
foreach(WoodType::cases() as $wood){
	$factories[] = $wood->name . '_DOOR';
	$factories[] = $wood->name . '_TRAPDOOR';
}
foreach($factories as $factory){
	$id = 'variants:' . strtolower($factory);
	NexlyBlocks::register($id, static fn(int $num) : Block => makeBlock($factory, $num), $category);
}
BlockPalette::getInstance()->apply();
$states = 0;
$ids = [];
foreach($factories as $factory){
	$id = 'variants:' . strtolower($factory);
	$mapping = BlockMappings::getInstance()->getMapping($id);
	foreach($mapping->getBlock()->generateStatePermutations() as $state){
		$data = $serializer->serializeBlock($state);
		$key = $data->getName();
		if($deserializer->deserialize($data) !== $state->getStateId() || $dictionary->lookupStateIdFromData($data) === null){
			throw new RuntimeException("Lost state of $key");
		}
		checkBoxes($state, $data, $factory === 'ANVIL' || str_ends_with($factory, '_DOOR'));
		++$states;
		if(isset($ids[$key])){ continue; }
		checkBlockItem($state->asItem(), $key);
		$ids[$key] = true;
	}
}
if(!$parser->parse('anvil')->equals($vanilla)){ throw new RuntimeException("Vanilla anvil alias replaced"); }
foreach(['oak_door' => VanillaBlocks::OAK_DOOR(), 'torch' => VanillaBlocks::TORCH(), 'redstone_torch' => VanillaBlocks::REDSTONE_TORCH()] as $alias => $block){
	if(!$parser->parse($alias)?->equals($block->asItem())){ throw new RuntimeException("Vanilla $alias alias replaced"); }
}

[$variantForms, $itemErrors] = checkBlockItems('variants:');
if($itemErrors !== []){ throw new RuntimeException(implode("\n", $itemErrors)); }
if(count($ids) !== $variantForms || $baseForms + $variantForms !== 140){ throw new RuntimeException("$baseForms + $variantForms block forms, expected 140"); }

/** Block item_visual, or null when the identifier has none. */
function itemVisual(string $id) : ?CompoundTag{
	$mapping = BlockMappings::getInstance()->getMapping($id) ?? throw new RuntimeException("no mapping for $id");
	return $mapping->getEntry()->getStates()->getRoot()->getCompoundTag('components')->getCompoundTag('minecraft:item_visual');
}

$sprite = 'geometry.nexly.carried_sprite';
foreach([
	'nexlytest:test_ladder' => 'test_ladder',
	'nexlytest:test_door' => 'nexly_item_wooden_door',
	'nexlytest:test_torch' => 'torch_on',
	'nexlytest:test_redstone_torch' => 'redstone_torch_on',
	'nexlytest:test_rail' => 'rail_normal',
	'nexlytest:test_powered_rail' => 'rail_golden',
	'nexlytest:test_detector_rail' => 'rail_detector',
	'nexlytest:test_activator_rail' => 'rail_activator',
	'variants:oak_door' => 'nexly_item_wooden_door',
	'variants:spruce_door' => 'nexly_item_spruce_door',
	'variants:oxidized_copper_door' => 'nexly_item_oxidized_copper_door',
	'variants:waxed_oxidized_copper_door' => 'nexly_item_oxidized_copper_door',
	'variants:weathered_copper_lantern' => 'nexly_item_weathered_copper_lantern',
	'variants:dyed_candle_red' => 'nexly_item_red_candle',
	'variants:soul_torch' => 'soul_torch',
	'variants:copper_torch' => 'copper_torch',
] as $id => $texture){
	$visual = itemVisual($id) ?? throw new RuntimeException("No item_visual for $id");
	$geometry = $visual->getCompoundTag('geometryDescription')?->getString('identifier', '');
	$materials = $visual->getCompoundTag('materialInstancesDescription')?->getCompoundTag('materials');
	if($geometry !== $sprite || $materials?->getCompoundTag('*') === null){
		throw new RuntimeException("$id: item_visual is not a carried sprite");
	}
	foreach($materials->getValue() as $target => $material){
		if($material->getString('texture', '') !== $texture){
			throw new RuntimeException("$id: material $target uses {$material->getString('texture', '')}, expected $texture");
		}
	}
}
foreach(['anvil', 'chipped_anvil', 'damaged_anvil'] as $name){
	$geometry = itemVisual("variants:$name")?->getCompoundTag('geometryDescription')?->getString('identifier', '');
	if($geometry !== 'geometry.anvil'){ throw new RuntimeException("$name must keep its 3D item model"); }
}
echo "OK   " . count($factories) . " extra factories, $states states, " . count($ids) . " variant identifiers, " . ($baseForms + $variantForms) . " block items\n";

// Flattened IDs share one PHP type but each final palette entry has its own overrides.
$registry = BlockMappings::getInstance();
$all = $registry->getMappings();
$blockIds = [];
foreach($all as $name => $mapping){
	$blockId = $mapping->getEntry()->getStates()->getRoot()->getCompoundTag('vanilla_block_data')?->getInt('block_id');
	if($blockId === null || isset($blockIds[$blockId])){
		throw new RuntimeException("Missing or repeated block_id for $name (value $blockId)");
	}
	$blockIds[$blockId] = $name;
}
echo "OK   " . count($blockIds) . " distinct palette block IDs\n";
$wood = $all['nexlytest:test_wood_log']->getBlock();
$material = 'minecraft:material_instances';
foreach([false, true, false] as $stripped){
	$wood->setStripped($stripped);
	$id = $stripped ? 'test_wood_stripped_log' : 'test_wood_log';
	foreach([\pocketmine\math\Axis::X, \pocketmine\math\Axis::Y, \pocketmine\math\Axis::Z] as $axis){
		$wood->setAxis($axis);
		$tag = $registry->getStateComponent($wood, $material);
		if($tag?->getCompoundTag('materials')?->getCompoundTag('*')?->getString('texture') !== $id . '_side'){
			throw new RuntimeException("Wrong palette entry for $id on axis $axis");
		}
	}
}
$withoutWood = $all;
unset($withoutWood['nexlytest:test_wood_log']);
$registry->setMappings($withoutWood);
if($registry->isCustom($wood) || $registry->getStateComponent($wood, $material) !== null){
	throw new RuntimeException('An old permutation remained active after a mapping replacement');
}
$registry->setMappings($all);
if(!$registry->isCustom($wood) || $registry->getStateComponent($wood, $material) === null){
	throw new RuntimeException('Restoring the palette did not invalidate a missing component');
}
echo "OK   flattened wood materials on all axes and palette cache replacement\n";

$targetInventories = [
	'nexlytest:test_ladder' => ['geometry.ladder', $sprite],
	'nexlytest:test_azalea' => ['geometry.nexly.azalea', 'geometry.nexly.azalea'],
	'nexlytest:test_stairs' => ['geometry.stair', 'geometry.stair'],
];
foreach($targetInventories as $id => [$worldGeometry, $inventoryGeometry]){
	$mapping = BlockMappings::getInstance()->getMapping($id) ?? throw new RuntimeException("No mapping for $id");
	checkBlockItem($mapping->getBlock()->asItem(), $id);
	$components = $mapping->getEntry()->getStates()->getRoot()->getCompoundTag('components');
	if($components->getCompoundTag('minecraft:geometry')?->getString('identifier', '') !== $worldGeometry
		|| itemVisual($id)?->getCompoundTag('geometryDescription')?->getString('identifier', '') !== $inventoryGeometry){
		throw new RuntimeException("$id has an unexpected world or inventory geometry");
	}
}

$azaleaId = 'nexlytest:test_azalea';
$azaleaMapping = BlockMappings::getInstance()->getMapping($azaleaId);
$azalea = $azaleaMapping->getBlock();
$azaleaComponents = $azaleaMapping->getEntry()->getStates()->getRoot()->getCompoundTag('components');
if($azaleaComponents->getTag('minecraft:random_offset') !== null){
	throw new RuntimeException('The azalea visual must align with its collision boxes without a random offset');
}
foreach([
	$azaleaComponents->getCompoundTag('minecraft:material_instances'),
	itemVisual($azaleaId)->getCompoundTag('materialInstancesDescription')
] as $materials){
	$materials = $materials?->getCompoundTag('materials');
	foreach(['*' => 'test_azalea', 'canopy' => 'azalea_side', 'top' => 'azalea_top'] as $target => $texture){
		if($materials?->getCompoundTag($target)?->getString('texture', '') !== $texture){
			throw new RuntimeException("$azaleaId must use $texture for material $target in world and inventory");
		}
	}
}

checkBoxes($azalea, $serializer->serializeBlock($azalea), false);
$trunkCollision = false;
$canopyCollision = false;
foreach($azalea->getCollisionBoxes() as $box){
	$width = $box->maxX - $box->minX;
	$depth = $box->maxZ - $box->minZ;
	$trunkCollision = $trunkCollision || ($box->minY === 0.0 && $box->maxY > 0 && $width < 0.5 && $depth < 0.5);
	$canopyCollision = $canopyCollision || ($box->minY > 0 && $box->maxY >= 0.75 && $width >= 0.5 && $depth >= 0.5);
}
if(!$trunkCollision || !$canopyCollision){
	throw new RuntimeException('Missing separate azalea trunk and leaf collisions');
}

$models = [];
foreach(glob(__DIR__ . '/../resources/pack/models/blocks/*.json') as $file){
	$document = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
	foreach($document['minecraft:geometry'] as $model){
		$identifier = $model['description']['identifier'];
		if(in_array($identifier, ['geometry.nexly.azalea', 'geometry.stair'], true)){
			$models[$identifier] = $model;
		}
	}
}
$azaleaModel = $models['geometry.nexly.azalea'] ?? throw new RuntimeException('Azalea model is missing from the pack');
$canopy = false;
$stemAngles = [];
foreach($azaleaModel['bones'] as $bone){
	foreach($bone['cubes'] ?? [] as $cube){
		$faces = $cube['uv'] ?? [];
		if(($faces['up']['material_instance'] ?? null) === 'top'){
			$canopy = true;
			if(isset($faces['down'])){
				throw new RuntimeException('Azalea foliage must be open underneath');
			}
		}

		[$width, $height, $depth] = $cube['size'];
		if($height <= 0 || $cube['origin'][1] >= 8 || (($width == 0) === ($depth == 0))){
			continue;
		}
		$stemAngles[] = ($width == 0 ? 90 : 0) + ($bone['rotation'][1] ?? 0) + ($cube['rotation'][1] ?? 0);
	}
}
$crossed = false;
foreach($stemAngles as $a){
	foreach($stemAngles as $b){
		$crossed = $crossed || abs(cos(deg2rad($a - $b))) < 0.00001;
	}
}
if(!$canopy || !$crossed){
	throw new RuntimeException('Azalea must have an open canopy and two crossed stem planes');
}

$transforms = ($models['geometry.stair'] ?? throw new RuntimeException('Stair model is missing from the pack'))['item_display_transforms'];
foreach([
	'gui' => [30, 45, 0],
	'firstperson_righthand' => [0, -45, 0],
	'thirdperson_righthand' => [75, 135, 0],
] as $display => $rotation){
	if(($transforms[$display]['rotation'] ?? null) != $rotation){
		throw new RuntimeException("Unexpected stair item rotation for $display");
	}
}
echo "OK   ladder sprite, 3D azalea and stair inventory transforms\n";

