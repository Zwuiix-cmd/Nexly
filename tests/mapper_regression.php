<?php

/*
 * Regression check of every NexlyTestKit block family, without a server.
 * Usage: php tests/mapper_regression.php   (exit code 1 on any failure)
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Vanilla\HeadBlock;
use Nexly\Blocks\Vanilla\NexlyFence;
use Nexly\Blocks\Vanilla\NexlyGlassPane;
use Nexly\Blocks\Vanilla\NexlySapling;
use Nexly\Items\Creative\CreativeInfo;
use Nexly\Items\ItemVersion;
use Nexly\Mappings\BlockMappings;
use pocketmine\item\Item;
use pocketmine\item\ItemBlock;
use pocketmine\item\StringToItemParser;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\inventory\CreativeCategory;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;

/** family => [VanillaBlocks factory, expected permutations, expected palette states per identifier] */
const FAMILIES = [
	'ageable_wheat' => ['WHEAT', 8, 8], 'wood_log' => ['OAK_LOG', 3, 3], 'leaves' => ['OAK_LEAVES', 0, 4],
	'grass_path' => ['GRASS_PATH', 0, 1], 'sapling' => ['OAK_SAPLING', 0, 2], 'stairs' => ['OAK_STAIRS', 40, 40],
	'slab' => ['OAK_SLAB', 4, 4], 'door' => ['OAK_DOOR', 32, 64], 'fence' => ['OAK_FENCE', 16, 16],
	'fence_gate' => ['OAK_FENCE_GATE', 16, 16], 'wall' => ['COBBLESTONE_WALL', 162, 162], 'trapdoor' => ['OAK_TRAPDOOR', 16, 32],
	'hopper' => ['HOPPER', 0, 10], 'furnace' => ['FURNACE', 4, 4], 'head' => ['MOB_HEAD', 80, 80], 'ladder' => ['LADDER', 4, 4],
	'farmland' => ['FARMLAND', 8, 8], 'flower' => ['DANDELION', 0, 1], 'redstone_torch' => ['REDSTONE_TORCH', 5, 5],
	'torch' => ['TORCH', 5, 5], 'end_rod' => ['END_ROD', 6, 6], 'button' => ['STONE_BUTTON', 12, 12],
	'pressure_plate' => ['STONE_PRESSURE_PLATE', 16, 16], 'floor_sign' => ['OAK_SIGN', 16, 16],
	'wall_sign' => ['OAK_WALL_SIGN', 4, 4], 'candle' => ['CANDLE', 8, 8], 'bell' => ['BELL', 16, 16],
	'campfire' => ['CAMPFIRE', 8, 8], 'flower_pot' => ['FLOWER_POT', 0, 1], 'brewing_stand' => ['BREWING_STAND', 8, 8],
	'anvil' => ['ANVIL', 4, 4], 'lantern' => ['LANTERN', 2, 2], 'rail' => ['RAIL', 10, 10],
	'powered_rail' => ['POWERED_RAIL', 12, 12], 'detector_rail' => ['DETECTOR_RAIL', 12, 12],
	'activator_rail' => ['ACTIVATOR_RAIL', 12, 12], 'double_plant' => ['ROSE_BUSH', 2, 2],
	'wither_rose' => ['WITHER_ROSE', 0, 1], 'cactus_flower' => ['CACTUS_FLOWER', 0, 1],
	'azalea' => ['AZALEA', 0, 1], 'nether_fungus' => ['CRIMSON_FUNGUS', 0, 1], 'glass' => ['GLASS', 0, 1],
	'glass_pane' => ['GLASS_PANE', 16, 16], 'lever' => ['LEVER', 16, 16], 'slime' => ['SLIME', 0, 1],
	'cactus' => ['CACTUS', 0, 16], 'colored_wool' => ['WOOL', 0, 1],
];

function findProperty(object $object, string $name) : ?ReflectionProperty{
	for($class = new ReflectionClass($object); $class !== false; $class = $class->getParentClass()){
		if($class->hasProperty($name)){
			return $class->getProperty($name);
		}
	}
	return null;
}

/** Same construction as NexlyTestKit::makeBlock(). */
function makeBlock(string $factory, int $id) : Block{
	$prototype = VanillaBlocks::$factory();
	$typeInfo = findProperty($prototype, 'typeInfo')->getValue($prototype);
	$idInfo = new BlockIdentifier($id, $prototype->getIdInfo()->getTileClass());
	if($factory === 'OAK_FENCE'){ return new NexlyFence($idInfo, $prototype->getName(), $typeInfo); }
	if($factory === 'GLASS_PANE'){ return new NexlyGlassPane($idInfo, $prototype->getName(), $typeInfo); }
	if($factory === 'WHEAT'){ return new \Nexly\Blocks\Vanilla\NexlyWheat($idInfo, $prototype->getName(), $typeInfo); }
	if($factory === 'OAK_SIGN' || $factory === 'OAK_WALL_SIGN'){
		// Copying the vanilla callback would return the vanilla oak sign.
		$sign = new $prototype($idInfo, $prototype->getName(), $typeInfo, $prototype->getWoodType(),
			static function() use (&$sign) : \pocketmine\item\ItemBlock{ return new \pocketmine\item\ItemBlock(clone $sign); });
		return $sign;
	}
	if($factory === 'MOB_HEAD'){ return new HeadBlock($idInfo, $prototype->getName(), 'mob_head', $typeInfo, skinTexture: true); }

	$class = new ReflectionClass($prototype);
	$args = [];
	foreach($class->getConstructor()->getParameters() as $index => $parameter){
		$args[] = match(true){
			$index === 0 => $idInfo,
			$index === 1 => $prototype->getName(),
			$index === 2 => $typeInfo,
			($property = findProperty($prototype, $parameter->getName())) !== null => $property->getValue($prototype),
			default => $parameter->getDefaultValue(),
		};
	}
	return $factory === 'OAK_SAPLING' ? new NexlySapling(...$args) : $class->newInstanceArgs($args);
}

/** @return array<string, list<string>> geometry identifier => bone names, from the shipped resource pack */
function loadGeometries() : array{
	$geometries = [];
	foreach(glob(__DIR__ . '/../resources/pack/models/blocks/*.json') as $file){
		$json = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		foreach($json['minecraft:geometry'] as $geometry){
			$id = $geometry['description']['identifier'];
			$bones = array_column($geometry['bones'], 'name');
			if(isset($geometries[$id]) || count($bones) !== count(array_unique($bones))){
				throw new RuntimeException("Duplicate geometry or bone in $file");
			}
			$geometries[$id] = $bones;
			$limits = [$geometry['description']['texture_width'] ?? 16, $geometry['description']['texture_height'] ?? 16];
			foreach($geometry['bones'] as $bone){
				if(isset($bone['parent']) && !in_array($bone['parent'], $bones, true)){
					throw new RuntimeException("Unknown parent in $id");
				}
				foreach($bone['cubes'] ?? [] as $cube){
					foreach($cube['uv'] ?? [] as $face => $uv){
						if(!is_array($uv) || !isset($uv['uv_size'])){ continue; }
						foreach($limits as $i => $limit){
							$start = $uv['uv'][$i];
							$end = $start + $uv['uv_size'][$i];
							if(min($start, $end) < 0 || max($start, $end) > $limit){
								throw new RuntimeException("$id / {$bone['name']} / $face has out-of-bounds UVs");
							}
						}
					}
				}
			}
		}
	}
	return $geometries;
}

/**
 * Evaluates the Molang subset of the permutation conditions against one state:
 * one `q.block_state('x') == value`, or several as `(a) && (b)`. Anything else throws.
 */
function matches(string $condition, array $state) : bool{
	$terms = str_starts_with($condition, '(') && str_ends_with($condition, ')') ? explode(') && (', substr($condition, 1, -1)) : [$condition];
	$result = true;
	foreach($terms as $term){
		if(preg_match("/^q\\.block_state\\('([a-z0-9_:]+)'\\) == (?:(-?\\d+)|'([a-z0-9_]*)')$/D", $term, $m) !== 1){
			throw new RuntimeException("unsupported condition: $condition");
		}
		if(!array_key_exists($m[1], $state)){
			throw new RuntimeException("condition uses unknown state '{$m[1]}'");
		}
		// No early return: every term must be valid, even after a false one.
		$result = $state[$m[1]] === (isset($m[3]) ? $m[3] : (int) $m[2]) && $result;
	}
	return $result;
}

/** @return array<string, mixed> state name => plain PHP value */
function plainStates(BlockStateData $data) : array{
	return array_map(static fn($tag) => $tag instanceof StringTag ? $tag->getValue() : (int) $tag->getValue(), $data->getStates());
}

/**
 * Decode Bedrock's reflected X axis, then scale and rotate around the centre
 * (X, Y, Z in that order), then translate. All values below are in pixels.
 *
 * @return list<float>
 */
function worldBounds(array $box, ?CompoundTag $transform) : array{
	[$x, $y, $z, $maxX, $maxY, $maxZ] = $box;
	$box = [16 - $maxX, $y, $z, 16 - $x, $maxY, $maxZ];
	if($transform !== null){
		foreach(['X', 'Y', 'Z'] as $i => $axis){
			$scale = $transform->getFloat('S' . $axis);
			$box[$i] = 8 + ($box[$i] - 8) * $scale;
			$box[$i + 3] = 8 + ($box[$i + 3] - 8) * $scale;
		}
		foreach(['X' => [1, 2], 'Y' => [2, 0], 'Z' => [0, 1]] as $axis => [$a, $b]){
			for($i = ($transform->getInt('R' . $axis) % 4 + 4) % 4; $i > 0; --$i){
				[$box[$a], $box[$b], $box[$a + 3], $box[$b + 3]] = [16 - $box[$b + 3], $box[$a], 16 - $box[$b], $box[$a + 3]];
			}
		}
		foreach(['X', 'Y', 'Z'] as $i => $axis){
			$offset = 16 * $transform->getFloat('T' . $axis);
			$box[$i] += $offset;
			$box[$i + 3] += $offset;
		}
	}
	return array_map(static fn(float $v) => round($v, 3), $box);
}

function checkBoxes(Block $state, BlockStateData $data, bool $checkSelection) : void{
	$root = BlockMappings::getInstance()->getMapping($data->getName())->getEntry()->getStates()->getRoot();
	$components = $root->getCompoundTag('components');
	$values = plainStates($data);
	foreach($root->getListTag('permutations') as $permutation){
		if(matches($permutation->getString('condition'), $values)){
			$components = $components->merge($permutation->getCompoundTag('components'));
			break;
		}
	}
	$friction = $components->getCompoundTag('minecraft:friction')->getFloat('value');
	if(abs(1 - $friction - $state->getFrictionFactor()) > 0.00001){
		throw new RuntimeException("Surface friction mismatch for " . $data->getName());
	}
	$expected = [];
	foreach($state->getCollisionBoxes() as $a){
		$expected[] = array_map(static fn(float $v) => round($v * 16, 3), [$a->minX, $a->minY, $a->minZ, $a->maxX, $a->maxY, $a->maxZ]);
	}
	$actual = [];
	$transform = $components->getCompoundTag('minecraft:transformation');
	$collision = $components->getCompoundTag('minecraft:collision_box');
	foreach($collision->getListTag('boxes') as $box){
		$actual[] = worldBounds(array_map(static fn(string $key) => $box->getFloat($key), ['minX', 'minY', 'minZ', 'maxX', 'maxY', 'maxZ']), $transform);
	}
	sort($expected);
	sort($actual);
	if((bool) $collision->getByte('enabled') !== ($expected !== []) || $actual !== $expected){
		throw new RuntimeException("Collision mismatch " . json_encode([$expected, $actual]) . " for " . $data->toNbt());
	}
	if($checkSelection){
		$selection = $components->getCompoundTag('minecraft:selection_box');
		[$x, $y, $z] = array_map(static fn($tag) => $tag->getValue(), $selection->getListTag('origin')->getValue());
		[$w, $h, $d] = array_map(static fn($tag) => $tag->getValue(), $selection->getListTag('size')->getValue());
		$selected = worldBounds([$x + 8, $y, $z + 8, $x + 8 + $w, $y + $h, $z + 8 + $d], $transform);
		if(!$selection->getByte('enabled') || [$selected] !== $expected){
			throw new RuntimeException("Selection mismatch for " . $data->toNbt());
		}
	}
}

/** @return string[] problems found in one component compound */
function checkComponents(CompoundTag $components, array $geometries) : array{
	$errors = [];
	foreach($components->getValue() as $name => $tag){
		if($name === 'minecraft:map_color' && $tag instanceof StringTag){
			continue;
		}
		if(!$tag instanceof CompoundTag){
			$errors[] = "component $name is " . get_class($tag) . ', expected CompoundTag';
			continue;
		}
		$found = [];
		if($name === 'minecraft:geometry'){
			$found[] = $tag;
		}elseif($name === 'minecraft:item_visual' || $name === 'minecraft:embedded_visual'){
			foreach($tag->getValue() as $child){
				if($child instanceof CompoundTag && $child->getTag('identifier') !== null){
					$found[] = $child;
				}
			}
		}
		foreach($found as $geometry){
			$identifier = $geometry->getString('identifier');
			if(str_starts_with($identifier, 'minecraft:')){
				continue;
			}
			if(!isset($geometries[$identifier])){
				$errors[] = "$name references missing geometry $identifier";
				continue;
			}
			foreach(array_keys($geometry->getCompoundTag('bone_visibility')?->getValue() ?? []) as $bone){
				if(!in_array((string) $bone, $geometries[$identifier], true)){
					$errors[] = "$name: bone '$bone' does not exist in $identifier";
				}
			}
		}
	}
	return $errors;
}

/** @return string[] */
function checkFamily(string $stringId, int $expectedPermutations, int $expectedStates, array $geometries) : array{
	$errors = [];
	$mapping = BlockMappings::getInstance()->getMapping($stringId) ?? throw new RuntimeException("no mapping for $stringId");
	$builder = $mapping->getBuilder();

	$identifiers = [];
	foreach(BlockMappings::getInstance()->getMappings() as $id => $other){
		if($other->getBuilder() === $builder){
			$identifiers[$id] = $other;
		}
	}

	foreach($identifiers as $id => $variant){
		$root = $variant->getEntry()->getStates()->getRoot();
		if(!$root instanceof CompoundTag){
			return ["$id: NBT root is not a compound"];
		}
		foreach(['components' => CompoundTag::class, 'permutations' => ListTag::class, 'properties' => ListTag::class, 'traits' => ListTag::class,
			'menu_category' => CompoundTag::class, 'blockTags' => ListTag::class, 'vanilla_block_data' => CompoundTag::class, 'molangVersion' => IntTag::class] as $key => $type){
			if(!$root->getTag($key) instanceof $type){
				return ["$id: tag '$key' missing or not a $type"];
			}
		}
		$components = $root->getCompoundTag('components');
		if($components->count() === 0){
			$errors[] = "$id: no base components";
		}
		array_push($errors, ...array_map(static fn(string $e) => "$id: $e", checkComponents($components, $geometries)));

		// Every palette state of this identifier, as plain PHP values.
		$states = [];
		foreach(BlockPalette::getInstance()->getStates() as $entry){
			if($entry->getStateName() === $id){
				$states[] = plainStates($entry->generateStateData());
			}
		}
		if(count($states) !== $expectedStates){
			$errors[] = "$id: " . count($states) . " palette states, expected $expectedStates";
		}
		if(count(array_unique(array_map('serialize', $states))) !== count($states)){
			$errors[] = "$id: duplicate palette states";
		}

		// Declared properties (PM) plus trait states must multiply out to the palette.
		$declared = [];
		foreach($root->getListTag('properties') as $property){
			$values = [];
			foreach($property->getListTag('enum') as $value){
				if(!$value instanceof ByteTag && !$value instanceof IntTag && !$value instanceof StringTag){
					$errors[] = "$id: property enum has type " . get_class($value);
				}
				$values[] = $value->getValue();
			}
			if($values === [] || count(array_unique($values)) !== count($values)){
				$errors[] = "$id: property {$property->getString('name')} has empty or duplicate values";
			}
			$declared[$property->getString('name')] = count($values);
		}
		foreach($states[0] ?? [] as $name => $_){
			$count = count(array_unique(array_column($states, $name)));
			if(isset($declared[$name]) && $declared[$name] !== $count){
				$errors[] = "$id: property $name declares {$declared[$name]} values, palette has $count";
			}
			if(!isset($declared[$name]) && $root->getListTag('traits')->count() === 0){
				$errors[] = "$id: palette state $name is not declared in properties";
			}
			$declared[$name] = $count;
		}
		if(array_product($declared) !== count($states)){
			$errors[] = "$id: palette is not the cartesian product of its properties (" . array_product($declared) . ' != ' . count($states) . ')';
		}

		$conditions = [];
		foreach($root->getListTag('permutations') as $i => $permutation){
			if(!$permutation instanceof CompoundTag || !$permutation->getTag('condition') instanceof StringTag || !$permutation->getTag('components') instanceof CompoundTag){
				$errors[] = "$id: permutation $i has wrong tag types";
				continue;
			}
			$condition = $permutation->getString('condition');
			$permutationComponents = $permutation->getCompoundTag('components');
			if($condition === '' || $permutationComponents->count() === 0){
				$errors[] = "$id: permutation $i has an empty condition or no component";
			}
			array_push($errors, ...array_map(static fn(string $e) => "$id: permutation $i: $e", checkComponents($permutationComponents, $geometries)));
			$conditions[] = $condition;
		}
		if(count($conditions) !== $expectedPermutations){
			$errors[] = "$id: " . count($conditions) . " permutations, expected $expectedPermutations";
		}
		if(count(array_unique($conditions)) !== count($conditions)){
			$errors[] = "$id: duplicate permutation conditions";
		}

		// Each state must be selected by exactly one permutation, and each permutation must be reachable.
		if($conditions !== []){
			$hits = array_fill(0, count($conditions), 0);
			$bad = [];
			foreach($states as $state){
				$matched = 0;
				foreach($conditions as $i => $condition){
					if(matches($condition, $state)){
						++$matched;
						++$hits[$i];
					}
				}
				if($matched !== 1){
					$bad[] = json_encode($state) . " matches $matched";
				}
			}
			if($bad !== []){
				$errors[] = "$id: " . count($bad) . " states not matched exactly once, first: {$bad[0]}";
			}
			if(in_array(0, $hits, true)){
				$errors[] = "$id: unreachable permutation(s)";
			}
		}
	}

	if(str_ends_with($stringId, '_door')){
		$root = $mapping->getEntry()->getStates()->getRoot();
		if(str_contains($root->toString(), 'upper_block_bit')){
			$errors[] = "$stringId: upper_block_bit present in NBT";
		}
		foreach(BlockPalette::getInstance()->getStates() as $entry){
			if($entry->getStateName() === $stringId && isset($entry->generateStateData()->getStates()['upper_block_bit'])){
				$errors[] = "$stringId: upper_block_bit present in palette";
				break;
			}
		}
	}

	return $errors;
}

/** A block form must stay a plain ItemBlock of its own block, never a block_placer item. */
function checkBlockItem(Item $item, string $id) : void{
	$converter = TypeConverter::getInstance();
	$codec = $converter->getItemTranslator();
	$check = static function(Item $item, string $step) use ($id) : void{
		if(!$item instanceof ItemBlock){
			throw new RuntimeException("$id: $step is " . get_class($item) . ', expected ItemBlock');
		}
		$name = GlobalBlockStateHandlers::getSerializer()->serializeBlock($item->getBlock())->getName();
		if($name !== $id){
			throw new RuntimeException("$id: $step places $name");
		}
	};
	$check($item, 'starting item');

	[$num, $meta, $runtime] = $codec->toNetworkId($item);
	if($converter->getItemTypeDictionary()->fromIntId($num) !== $id){
		throw new RuntimeException("$id: network item is " . $converter->getItemTypeDictionary()->fromIntId($num));
	}
	$data = GlobalBlockStateHandlers::getSerializer()->serializeBlock($item->getBlock());
	if($runtime === null || !$converter->getBlockTranslator()->getBlockStateDictionary()->generateDataFromStateId($runtime)?->equals($data)){
		throw new RuntimeException("$id: block runtime ID " . var_export($runtime, true) . ' does not point to its block');
	}

	$parsed = StringToItemParser::getInstance()->parse($id) ?? throw new RuntimeException("$id: not parsable");
	$returned = $codec->fromNetworkId($num, $meta, $runtime);
	foreach(['parsed item' => $parsed, 'round-tripped item' => $returned] as $step => $other){
		$check($other, $step);
		if(!$other->equals($item)){
			throw new RuntimeException("$id: $step differs from the starting item");
		}
	}
}

/**
 * Checks every registered item of a namespace, flattened variants included.
 *
 * @return array{int, list<string>} number of block forms, problems found
 */
function checkBlockItems(string $namespace) : array{
	$count = 0;
	$errors = [];
	foreach(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries() as $entry){
		$id = $entry->getStringId();
		if(!str_starts_with($id, $namespace)){
			continue;
		}
		++$count;
		try{
			if($entry->isComponentBased() || $entry->getVersion() !== ItemVersion::NONE->getValue()){
				throw new RuntimeException("$id: network entry is component based or version {$entry->getVersion()}");
			}
			$root = $entry->getComponentNbt()->getRoot();
			if($root instanceof CompoundTag && $root->getCompoundTag('components')?->getTag('minecraft:block_placer') !== null){
				throw new RuntimeException("$id: replaced by a block_placer item");
			}
			if(BlockMappings::getInstance()->getMapping($id) === null){
				throw new RuntimeException("$id: no block mapping");
			}
		}catch(Throwable $e){
			$errors[] = $e->getMessage();
		}
	}
	return [$count, $errors];
}

// Warnings (undefined index in a mapper, etc.) must fail the family, not scroll past.
set_error_handler(static function(int $severity, string $message, string $file, int $line) : bool{
	if((error_reporting() & $severity) === 0){
		return false;
	}
	throw new ErrorException($message, 0, $severity, $file, $line);
});

$geometries = loadGeometries();
$category = new CreativeInfo(CreativeCategory::NATURE);
$failed = 0;
foreach(FAMILIES as $name => [$factory, $expectedPermutations, $expectedStates]){
	$stringId = 'nexlytest:test_' . $name;
	try{
		// register() requires a static closure taking the numeric id.
		NexlyBlocks::register($stringId, static fn(int $id) : Block => makeBlock($factory, $id), $category);
		$errors = checkFamily($stringId, $expectedPermutations, $expectedStates, $geometries);
	}catch(Throwable $e){
		$errors = [get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'];
	}
	if($errors === []){
		echo "OK   $name ($expectedPermutations permutations, $expectedStates states)\n";
		continue;
	}
	++$failed;
	echo "FAIL $name\n";
	$errors = array_values(array_unique($errors));
	foreach(array_slice($errors, 0, 8) as $error){
		echo "       $error\n";
	}
	if(count($errors) > 8){
		echo '       ... ' . (count($errors) - 8) . " more\n";
	}
}

BlockPalette::getInstance()->apply();
$converter = TypeConverter::getInstance();
$dictionary = $converter->getBlockTranslator()->getBlockStateDictionary();
$serializer = GlobalBlockStateHandlers::getSerializer();
$deserializer = GlobalBlockStateHandlers::getDeserializer();
$tested = $items = 0;
foreach(FAMILIES as $name => [$factory]){
	$id = 'nexlytest:test_' . $name;
	$mapping = BlockMappings::getInstance()->getMapping($id);
	if($mapping === null){ continue; }
	try{
		$block = $mapping->getBlock();
		$seen = [];
		$boxed = 0;
		foreach($block->generateStatePermutations() as $state){
			$data = $serializer->serializeBlock($state);
			$checkSelection = $name === 'door' || $name === 'anvil';
			checkBoxes($state, $data, $checkSelection);
			if($checkSelection){ ++$boxed; }
			if($name === 'door' || $name === 'double_plant'){
				// Old worlds stored a boolean half instead of multi_block_part.
				$old = $data->getStates();
				$old['upper_block_bit'] = new ByteTag($old['minecraft:multi_block_part']->getValue());
				unset($old['minecraft:multi_block_part']);
				if($deserializer->deserialize(new BlockStateData($data->getName(), $old, $data->getVersion())) !== $state->getStateId()){
					throw new RuntimeException("Old upper_block_bit state lost: " . $data->toNbt());
				}
			}
			$network = $dictionary->lookupStateIdFromData($data);
			if($network === null || !$dictionary->generateDataFromStateId($network)->equals($data)){
				throw new RuntimeException("No exact network entry for " . $data->toNbt());
			}
			// The local water-search cache is deliberately omitted by VanillaBlockMappings.
			$expected = $state instanceof pocketmine\block\Farmland ? (clone $state)->setWaterPositionIndex(-1) : $state;
			if($deserializer->deserialize($data) !== $expected->getStateId()){
				throw new RuntimeException("Lost state " . $state->getStateId() . " via " . $data->toNbt());
			}
			++$tested;
			$item = $state->asItem();
			if(!$item instanceof ItemBlock){
				throw new RuntimeException("$id: state item is " . get_class($item) . ', expected ItemBlock');
			}
			if(isset($seen[$item->getStateId()])){ continue; }
			$seen[$item->getStateId()] = true;
			$networkName = $serializer->serializeBlock($item->getBlock())->getName();
			if(!str_starts_with($networkName, 'nexlytest:')){
				throw new RuntimeException("Unexpected item ID $networkName for $id");
			}
			checkBlockItem($item, $networkName);
			++$items;
		}
		$expectedBoxed = ['door' => 64, 'anvil' => 12][$name] ?? 0;
		if($boxed !== $expectedBoxed){
			throw new RuntimeException("$boxed box states checked, expected $expectedBoxed");
		}
	}catch(Throwable $e){
		echo "CODEC FAIL $name: {$e->getMessage()}\n";
		++$failed;
	}
}
echo "Checked $tested block states and $items item stacks\n";
echo "\n" . (count(FAMILIES) - $failed) . '/' . count(FAMILIES) . " families passed\n";
[$baseForms, $itemErrors] = checkBlockItems('nexlytest:');
foreach($itemErrors as $error){
	echo "ITEM FAIL $error\n";
}
echo "Checked $baseForms base block items, " . count($itemErrors) . " failed\n";
if($baseForms !== $items){ throw new RuntimeException("$baseForms entries for $items block items"); }
if($failed !== 0 || $itemErrors !== []){ exit(1); }
