<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Components\MovableBlockComponent;
use Nexly\Blocks\Components\ConnectionRuleComponent;
use Nexly\Blocks\Components\SupportBlockComponent;
use Nexly\Blocks\Components\Types\ConnectionType;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\HorizontalFace;
use Nexly\Blocks\Components\Types\PlacementFace;
use Nexly\Blocks\Components\Types\SupportShape;
use Nexly\Blocks\Vanilla\NexlyFence;
use Nexly\Blocks\Vanilla\NexlyGlassPane;
use pocketmine\block\Fence;
use pocketmine\block\GlassPane;
use pocketmine\block\utils\StairShape;
use pocketmine\item\ItemBlock;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Mappings\BlockMappings;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Blocks\Vanilla\TraitBlock;
use Nexly\Blocks\Components\PlacementFilterBlockComponent;
use Nexly\Blocks\Components\Types\NbtDescriptor;
use Nexly\Blocks\Components\Types\PlacementCondition;
use Nexly\Helpers\MolangHelper;
use Nexly\Items\Creative\CreativeInfo;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;
use pocketmine\block\VanillaBlocks;
use pocketmine\inventory\CreativeCategory;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;

$specs = [
	'yaw' => [16, new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('sixteen_way_rotation'), 90.0)],
	'look' => [6, new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('facing_direction'), 90.0)],
	'contact' => [12, new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('block_face', 'vertical_half'))],
	'links' => [16, new BlockTrait(TraitId::CONNECTION, new TraitState('cardinal_connections'))],
	'steps' => [40, new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('corner_and_cardinal_direction')), new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('vertical_half'))],
	'fixed' => [4, new BlockTrait(TraitId::MULTI_BLOCK, new TraitState('multi_block_part'), 0.0, 'west', 4)],
	'filtered' => [6, new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('block_face'))],
];
foreach (['up', 'down', 'east'] as $axis) {
	foreach ([2, 3, 4] as $parts) {
		$specs[$axis . $parts] = [$parts * 4, new BlockTrait(TraitId::MULTI_BLOCK, new TraitState('multi_block_part'), 0.0, $axis, $parts), new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('cardinal_direction'))];
	}
}
$total = 0;
foreach ($specs as $key => $definition) {
	$expected = array_shift($definition);
	$id = 'traittest:' . $key;
	$builder = NexlyBlocks::buildComplex($id, static fn(int $id) : Opaque => new Opaque(
		new BlockIdentifier($id), 'Test Stone', new BlockTypeInfo(VanillaBlocks::STONE()->getBreakInfo())
	), new CreativeInfo(CreativeCategory::NATURE));
	foreach ($definition as $trait) {
		$builder->addTrait($trait);
	}
	if ($key === 'filtered') {
		$builder->addComponent(new PlacementFilterBlockComponent([new PlacementCondition(['up'], ['minecraft:stone'])]));
	}
	$block = $builder->register(false)->paletteBlock($id);
	if (!$block instanceof TraitBlock) {
		throw new RuntimeException("No runtime assigned to $id");
	}
	$seen = [];
	foreach ($block->generateStatePermutations() as $state) {
		$encoded = GlobalBlockStateHandlers::getSerializer()->serializeBlock($state);
		$decoded = GlobalBlockStateHandlers::getDeserializer()->deserialize($encoded);
		if ($decoded !== $state->getStateId() || !$block->asItem()->equalsExact($state->asItem())) {
			throw new RuntimeException("State round-trip failed for $id");
		}
		$seen[$state->getStateId()] = true;
	}
	if (count($seen) !== $expected) {
		throw new RuntimeException("Expected $expected states for $id, got " . count($seen));
	}
	$total += count($seen);
}
echo 'OK   ' . count($specs) . " solid trait blocks, $total states and item normalization\n";

final class PlacementTestWorld extends World
{
	private array $blocks = [];
	/** @var list<array{int, int, int, int}> */
	public array $broken = [];

	public function __construct() {}

	public function isLoaded() : bool { return true; }

	public function isInWorld(int $x, int $y, int $z) : bool { return true; }

	public function isChunkLoaded(int $chunkX, int $chunkZ) : bool { return true; }

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$block = clone ($this->blocks[$x][$y][$z] ?? VanillaBlocks::AIR());
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$this->blocks[$x][$y][$z] = $block;
	}

	public function useBreakOn(Vector3 $vector, ?\pocketmine\item\Item &$item = null, ?\pocketmine\player\Player $player = null, bool $createParticles = false, array &$returnedItems = []) : bool
	{
		$target = $this->getBlockAt($vector->getFloorX(), $vector->getFloorY(), $vector->getFloorZ());
		$drops = 0;
		$tool = $item ?? \pocketmine\item\VanillaItems::DIAMOND_PICKAXE();
		foreach ($target->getAffectedBlocks() as $affected) {
			$pos = $affected->getPosition();
			$drops += count($affected->getDrops($tool));
			$this->blocks[$pos->getFloorX()][$pos->getFloorY()][$pos->getFloorZ()] = VanillaBlocks::AIR();
		}
		$this->broken[] = [$vector->getFloorX(), $vector->getFloorY(), $vector->getFloorZ(), $drops];
		return true;
	}
}

$makeOpaque = static fn (int $id, array $typeTags = []) : Opaque => new Opaque(
	new BlockIdentifier($id), 'Test Stone', new BlockTypeInfo(VanillaBlocks::STONE()->getBreakInfo(), $typeTags)
);
// Variant overrides are part of the final multi-block component list.
foreach (['base', 'permutation'] as $where) {
	$family = 'traittest:invalid_variant_' . $where;
	$variant = $family . '_alt';
	$builder = NexlyBlocks::buildComplex($family, static fn(int $id) => $makeOpaque($id))
		->addTrait(new BlockTrait(TraitId::MULTI_BLOCK, new TraitState('multi_block_part'), 0.0, 'up', 2))
		->addComponent(new MovableBlockComponent('popped'))
		->addPermutation(Permutation::create("q.block_state('minecraft:multi_block_part') == 0"));
	$baseRules = $where === 'base' ? [new MovableBlockComponent('push_pull')] : [];
	$partRules = $where === 'permutation' ? [new MovableBlockComponent('immovable')] : [];
	$builder->addPaletteEntry($variant, false, $baseRules, $partRules);
	$registry = BlockMappings::getInstance();
	$before = count($registry->getEntries());
	try {
		$builder->register(false);
		throw new RuntimeException("Accepted illegal $where movement override");
	} catch (InvalidArgumentException $e) {
		if (!str_contains($e->getMessage(), 'minecraft:movable') || $registry->getMapping($family) !== null
			|| $registry->getMapping($variant) !== null || count($registry->getEntries()) !== $before) {
			throw new RuntimeException('Invalid multi-block partly registered or rejected for an unrelated reason', 0, $e);
		}
	}
}
echo "OK   multi-block variant movement rules rejected before palette insertion\n";

$supportId = 'traittest:tag_support';
$supportBuilder = NexlyBlocks::buildComplex($supportId, static fn (int $id) => $makeOpaque($id, ['traittest:pm_support']));
$supportBuilder->setTags(['traittest:rock', 'traittest:mount']);
$supportBuilder->addTrait(new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('cardinal_direction')));
$support = $supportBuilder->register(false)->paletteBlock($supportId);
$support->setTraitState('minecraft:cardinal_direction', 'east');
// A builder mutation after registration changes neither the published palette entry nor runtime filters.
$supportBuilder->addTag('traittest:late');

$world = new PlacementTestWorld();
$testBlock = $makeOpaque(BlockTypeIds::newId());
$place = static function (array $filters, Block $on, int $face = Facing::UP) use ($world, $testBlock) : bool {
	$world->setBlockAt(0, 0, 0, $on);
	$placement = new PlacementFilterBlockComponent([new PlacementCondition(['up'], $filters)]);
	$block = new TraitBlock($testBlock, [
		new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('block_face'))
	], placementFilter: $placement->toNBT());
	$block->position($world, 0, 1, 0);
	$transaction = new BlockTransaction($world);
	$accepted = $block->place($transaction, $block->asItem(), $world->getBlockAt(0, 1, 0), $world->getBlockAt(0, 0, 0), $face, new Vector3(0.5, 1, 0.5));
	if (iterator_count($transaction->getBlocks()) !== (int) $accepted) {
		throw new RuntimeException('Unexpected placement transaction');
	}
	return $accepted;
};
$publishedTag = "q.any_tag('traittest:rock')";
$bothTags = "query.all_tags('traittest:mount', 'traittest:pm_support')";
$missingTag = "q.any_tag('traittest:missing')";
$cases = [
	["q.any_tag('traittest:missing', 'traittest:rock')", true],
	["query.any_tag('traittest:pm_support', 'traittest:missing')", true],
	[" Q.ALL_TAGS ( 'traittest:rock' , 'traittest:pm_support', 'traittest:mount' ) ", true],
	["q.all_tags('traittest:rock', 'traittest:missing')", false],
	["!q.any_tag('traittest:missing', 'traittest:rock')", false],
	["! query.any_tag('traittest:missing', 'traittest:late')", true],
	["!(q.all_tags('traittest:rock', 'traittest:missing'))", true],
	["!(query.all_tags('traittest:rock', 'traittest:mount'))", false],
	["q.any_tag('traittest:late')", false],
	["q.any_tag('TraitTest:rock')", false],
	['q.any_tag()', false],
	["q.any_tag('')", false],
	["q.all_tags('traittest:rock',)", false],
	['q.any_tag("traittest:rock")', false],
	["q.any_tag(traittest:rock)", false],
	["!q.block_has_any_tag('traittest:rock')", false],
	["q.any_tag('traittest:rock') || q.any_tag('traittest:missing')", true],
	["!!q.any_tag('traittest:rock')", true],
	[" \tQ.ANY_TAG ( 'traittest:rock' ) \n && QUERY.ALL_TAGS ( 'traittest:mount', 'traittest:pm_support' ) ", true],
	["$publishedTag && !$bothTags", false],
	["$publishedTag || $missingTag && !$bothTags", true],
	["$missingTag && !$publishedTag || $bothTags", true],
	["($publishedTag || $missingTag) && !$bothTags", false],
	["!($publishedTag && ($missingTag || !$bothTags))", true],
	["! ! !$publishedTag", false],
	["!!((!$missingTag) && (!!$bothTags))", true],
	[MolangHelper::and($publishedTag, MolangHelper::or($missingTag, MolangHelper::not($bothTags))), false],
	[MolangHelper::or($missingTag, MolangHelper::and($publishedTag, MolangHelper::not($missingTag), $bothTags)), true],
	[MolangHelper::not(MolangHelper::or($missingTag, MolangHelper::and($publishedTag, $bothTags))), false],
	["$publishedTag || q.block_has_any_tag('traittest:rock')", false],
	["!($missingTag && query.unknown('traittest:rock'))", false],
	["$publishedTag || q.all_tags('traittest:mount'", false],
	["!($missingTag && ())", false],
	["$publishedTag ||", false],
	["$publishedTag || || $bothTags", false],
	["$publishedTag || $missingTag && && $bothTags", false],
	["$publishedTag || ($missingTag && ($bothTags)", false],
	["($publishedTag || $missingTag)) && $bothTags", false],
	["q.any_tag('traittest:rock');", false],
	[' ', false],
];
foreach ($cases as [$expression, $expected]) {
	if ($place([new NbtDescriptor(tags: $expression)], $support) !== $expected) {
		throw new RuntimeException("Unexpected tag filter result for $expression");
	}
}
$wrongName = new NbtDescriptor('minecraft:stone', tags: "q.any_tag('traittest:rock')");
$wrongState = new NbtDescriptor($supportId, ['minecraft:cardinal_direction' => 'west'], "q.any_tag('traittest:rock')");
$right = new NbtDescriptor($supportId, ['minecraft:cardinal_direction' => 'east'], "q.all_tags('traittest:rock', 'traittest:pm_support')");
if ($place([$wrongName, $wrongState], $support) || !$place([$wrongName, $wrongState, $right], $support)
	|| $place([$right], $support, Facing::EAST)
	|| $place([new NbtDescriptor($supportId, tags: '')], $support)) {
	throw new RuntimeException('Name, states, placement face or invalid empty tag handling regressed');
}

$steps = new TraitBlock($testBlock, [
	new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState('corner_and_cardinal_direction'), blocksToCornerWith: [
		new NbtDescriptor(tags: "q.any_tag('minecraft:cornerable_stairs')"),
		new NbtDescriptor(tags: MolangHelper::and($publishedTag, MolangHelper::or($bothTags, $missingTag)))
	])
]);
$steps->position($world, 0, 1, 0);
foreach ([
	[VanillaBlocks::OAK_STAIRS()->setFacing(Facing::EAST), 'outer_right'],
	[$support, 'outer_right'],
	[VanillaBlocks::STONE(), 'none'],
] as [$neighbour, $expected]) {
	$world->setBlockAt(0, 1, -1, $neighbour);
	$state = clone $steps;
	$state->place(new BlockTransaction($world), $steps->asItem(), $world->getBlockAt(0, 1, 0), $world->getBlockAt(0, 0, 0), Facing::UP, new Vector3(0.5, 1, 0.5));
	if ($state->getTraitStates()['minecraft:corner'] !== $expected) {
		throw new RuntimeException('The stairs tag filter produced an unexpected corner');
	}
}

echo 'OK   ' . count($cases) . " tag expressions, descriptor combinations and corner matching\n";

$opaqueBuilder = static fn (string $id) => NexlyBlocks::buildComplex($id, static fn (int $id) => $makeOpaque($id));
$sideFilter = static fn (string $on) => new PlacementFilterBlockComponent([new PlacementCondition([PlacementFace::SIDE], [$on])]);
$topCondition = "q.block_state('minecraft:vertical_half') == 'top'";

// Root and permutation filters go through the real item placement path.
$placeSide = static function (Block $block, Block $on, float $y) use ($world) : ?Block {
	$world->setBlockAt(0, 0, 0, $on);
	$item = $block->asItem();
	if (!$item instanceof ItemBlock) {
		throw new RuntimeException('Placement filtered block lost its native ItemBlock');
	}
	$transaction = $item->getPlacementTransaction($world->getBlockAt(1, 0, 0), $world->getBlockAt(0, 0, 0), Facing::EAST, new Vector3(1.0, $y, 0.5));
	return $transaction?->fetchBlockAt(1, 0, 0);
};
foreach (['override' => $sideFilter('minecraft:stone'), 'permutation_only' => null] as $key => $root) {
	$id = 'traittest:placement_' . $key;
	$builder = $opaqueBuilder($id)->addTrait(new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('vertical_half')));
	if ($root !== null) {
		$builder->addComponent($root);
	}
	$builder->addPermutation(Permutation::create($topCondition)->addComponent($sideFilter('minecraft:dirt')));
	$block = $builder->register(false)->paletteBlock($id);
	foreach ([[0.25, 'bottom'], [0.5, 'bottom'], [0.75, 'top']] as [$y, $half]) {
		foreach (['stone' => VanillaBlocks::STONE(), 'dirt' => VanillaBlocks::DIRT()] as $name => $on) {
			$accepted = $half === 'top' ? $name === 'dirt' : ($root === null || $name === 'stone');
			$placed = $placeSide($block, $on, $y);
			if (($placed !== null) !== $accepted || ($placed instanceof TraitBlock && $placed->getTraitStates()['minecraft:vertical_half'] !== $half)) {
				throw new RuntimeException("Unexpected $key placement on $name at y=$y");
			}
		}
	}
}
$id = 'traittest:placement_stateless';
$block = $opaqueBuilder($id)->addComponent($sideFilter('minecraft:stone'))->register(false)->paletteBlock($id);
if ($placeSide($block, VanillaBlocks::STONE(), 0.5) === null || $placeSide($block, VanillaBlocks::DIRT(), 0.5) !== null) {
	throw new RuntimeException('Stateless placement filter not enforced');
}
echo "OK   root, permutation and stateless placement filters\n";

$id = 'traittest:support_stair';
$stair = $opaqueBuilder($id)
	->addTrait($specs['steps'][1])
	->addTrait($specs['steps'][2])
	->addComponent(new SupportBlockComponent(SupportShape::STAIR))
	->register(false)->paletteBlock($id);
$shapes = [
	'none' => StairShape::STRAIGHT,
	'inner_left' => StairShape::INNER_LEFT,
	'inner_right' => StairShape::INNER_RIGHT,
	'outer_left' => StairShape::OUTER_LEFT,
	'outer_right' => StairShape::OUTER_RIGHT,
];
$states = 0;
foreach ($stair->generateStatePermutations() as $state) {
	$values = $state->getTraitStates();
	$expected = VanillaBlocks::OAK_STAIRS()
		->setFacing(array_search($values['minecraft:cardinal_direction'], Face::ALL, true))
		->setUpsideDown($values['minecraft:vertical_half'] === 'top')
		->setShape($shapes[$values['minecraft:corner']]);
	foreach (Facing::ALL as $face) {
		if ($state->getSupportType($face) !== $expected->getSupportType($face)) {
			throw new RuntimeException("Stair support mismatch on face $face for " . json_encode($values));
		}
	}
	++$states;
}
if ($states !== 40) {
	throw new RuntimeException("Expected 40 stair support states, got $states");
}

$id = 'traittest:support_fence';
$fence = $opaqueBuilder($id)->addComponent(new SupportBlockComponent(SupportShape::FENCE))->register(false)->paletteBlock($id);
$id = 'traittest:support_override';
$override = $opaqueBuilder($id)
	->addTrait(new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('vertical_half')))
	->addPermutation(Permutation::create($topCondition)->addComponent(new SupportBlockComponent(SupportShape::FENCE)))
	->register(false)->paletteBlock($id);
foreach (Facing::ALL as $face) {
	$expected = VanillaBlocks::OAK_FENCE()->getSupportType($face);
	$override->setTraitState('minecraft:vertical_half', 'bottom');
	$bottom = $override->getSupportType($face);
	$override->setTraitState('minecraft:vertical_half', 'top');
	if ($fence->getSupportType($face) !== $expected || $override->getSupportType($face) !== $expected
		|| $bottom !== VanillaBlocks::STONE()->getSupportType($face)) {
		throw new RuntimeException("Fence support mismatch on face $face");
	}
}
echo "OK   stair and fence support shapes\n";

$fenceBlock = NexlyBlocks::buildComplex('traittest:conn_fence', static fn (int $id) => new Fence(
	new BlockIdentifier($id), 'Test Fence', new BlockTypeInfo(VanillaBlocks::OAK_FENCE()->getBreakInfo())
))->register(false)->paletteBlock('traittest:conn_fence');
$paneBlock = NexlyBlocks::buildComplex('traittest:conn_pane', static fn (int $id) => new GlassPane(
	new BlockIdentifier($id), 'Test Pane', new BlockTypeInfo(VanillaBlocks::GLASS_PANE()->getBreakInfo())
))->register(false)->paletteBlock('traittest:conn_pane');
$traitLinks = $opaqueBuilder('traittest:conn_links')
	->addTrait(new BlockTrait(TraitId::CONNECTION, new TraitState('cardinal_connections')))
	->register(false)->paletteBlock('traittest:conn_links');
if (!$fenceBlock instanceof NexlyFence || !$paneBlock instanceof NexlyGlassPane || !$traitLinks instanceof TraitBlock) {
	throw new RuntimeException('Expected custom fence, pane and connection trait runtimes');
}

$ruleAllNS = $opaqueBuilder('traittest:rule_all_ns')
	->addComponent(new ConnectionRuleComponent(ConnectionType::ALL, [HorizontalFace::NORTH, HorizontalFace::SOUTH]))
	->register(false)->paletteBlock('traittest:rule_all_ns');
$ruleOnlyFencesN = $opaqueBuilder('traittest:rule_fences_n')
	->addComponent(new ConnectionRuleComponent(ConnectionType::ONLY_FENCES, [HorizontalFace::NORTH]))
	->register(false)->paletteBlock('traittest:rule_fences_n');
$ruleNone = $opaqueBuilder('traittest:rule_none')
	->addComponent(new ConnectionRuleComponent(ConnectionType::NONE))
	->register(false)->paletteBlock('traittest:rule_none');
$rulePerm = $opaqueBuilder('traittest:rule_perm')
	->addTrait(new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('vertical_half')))
	->addComponent(new ConnectionRuleComponent(ConnectionType::NONE))
	->addPermutation(Permutation::create($topCondition)->addComponent(new ConnectionRuleComponent(ConnectionType::ONLY_FENCES, [HorizontalFace::NORTH])))
	->register(false)->paletteBlock('traittest:rule_perm');

$checkConnection = static function (Block $source, Block $neighbour, int $towards) : bool {
	$w = new PlacementTestWorld();
	$w->setBlockAt(0, 0, 0, $neighbour);
	$pos = (new Vector3(0, 0, 0))->getSide(Facing::opposite($towards));
	$placed = clone $source;
	$placed->position($w, $pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
	$w->setBlockAt($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ(), $placed);
	$placed->onNearbyBlockChange();
	$actual = $w->getBlockAt($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
	if ($actual instanceof TraitBlock) {
		return (bool) ($actual->getTraitStates()['minecraft:connection_' . Face::ALL[$towards]] ?? false);
	}
	if ($actual instanceof NexlyFence || $actual instanceof NexlyGlassPane) {
		return $actual->isConnectedAt($towards);
	}
	throw new RuntimeException('Unexpected connecting block class ' . $actual::class);
};

// Neighbour at (0,0,0): source placed to the north connects towards SOUTH (receiving face = NORTH).
// Source placed to the east connects towards WEST (receiving face = EAST).
foreach ([$fenceBlock, $paneBlock, $traitLinks] as $src) {
	if (!$checkConnection($src, $ruleAllNS, Facing::SOUTH) || $checkConnection($src, $ruleAllNS, Facing::WEST)) {
		throw new RuntimeException('ALL connection rule failed for ' . $src::class);
	}
	if ($checkConnection($src, $ruleNone, Facing::SOUTH)) {
		throw new RuntimeException('NONE connection rule failed for ' . $src::class);
	}
	$expectFence = $src instanceof NexlyFence;
	if ($checkConnection($src, $ruleOnlyFencesN, Facing::SOUTH) !== $expectFence || $checkConnection($src, $ruleOnlyFencesN, Facing::WEST)) {
		throw new RuntimeException('ONLY_FENCES connection rule failed for ' . $src::class);
	}
	$rulePermBottom = clone $rulePerm;
	$rulePermBottom->setTraitState('minecraft:vertical_half', 'bottom');
	$rulePermTop = clone $rulePerm;
	$rulePermTop->setTraitState('minecraft:vertical_half', 'top');
	if ($checkConnection($src, $rulePermBottom, Facing::SOUTH) || $checkConnection($src, $rulePermTop, Facing::SOUTH) !== $expectFence) {
		throw new RuntimeException('Permutation connection rule failed for ' . $src::class);
	}
	// Stair support block facing north, bottom half, straight: full on NORTH (towards=SOUTH), open on SOUTH (towards=NORTH) and EAST (towards=WEST).
	$stairNorth = clone $stair;
	$stairNorth->setTraitState('minecraft:cardinal_direction', 'north');
	$stairNorth->setTraitState('minecraft:vertical_half', 'bottom');
	$stairNorth->setTraitState('minecraft:corner', 'none');
	if (!$checkConnection($src, $stairNorth, Facing::SOUTH) || $checkConnection($src, $stairNorth, Facing::NORTH) || $checkConnection($src, $stairNorth, Facing::WEST)) {
		throw new RuntimeException('Stair support face connection mismatch for ' . $src::class);
	}
	// Fence support block has no full horizontal face.
	if ($checkConnection($src, $fence, Facing::SOUTH)) {
		throw new RuntimeException('Fence support block should not connect as full face for ' . $src::class);
	}
}
echo "OK   connection rules and support faces for fences, panes and trait links\n";

// Permutation-dependent placement filter on nearby block change + multi-block support break.
$permWorld = new PlacementTestWorld();
$permFiltered = BlockMappings::getInstance()->getMapping('traittest:placement_permutation_only')?->getBlock();
if (!$permFiltered instanceof TraitBlock) {
	throw new RuntimeException('Missing placement_permutation_only block');
}
$topBlock = clone $permFiltered;
$topBlock->setTraitState('minecraft:vertical_half', 'top');
$topBlock->position($permWorld, 1, 0, 0);
$permWorld->setBlockAt(0, 0, 0, VanillaBlocks::DIRT());
$permWorld->setBlockAt(1, 0, 0, $topBlock);
$topBlock->onNearbyBlockChange();
if ($permWorld->broken !== []) {
	throw new RuntimeException('Top permutation block broke while dirt support was present');
}
$permWorld->setBlockAt(0, 0, 0, VanillaBlocks::AIR());
$topBlock->onNearbyBlockChange();
if ($permWorld->broken !== [[1, 0, 0, 1]]) {
	throw new RuntimeException('Top permutation block did not break after dirt support was removed');
}
$permWorld->broken = [];
$bottomBlock = clone $permFiltered;
$bottomBlock->setTraitState('minecraft:vertical_half', 'bottom');
$bottomBlock->position($permWorld, 1, 0, 0);
$permWorld->setBlockAt(1, 0, 0, $bottomBlock);
$bottomBlock->onNearbyBlockChange();
if ($permWorld->broken !== []) {
	throw new RuntimeException('Bottom permutation block without filter should not break');
}

$multiFiltered = $opaqueBuilder('traittest:multi_filtered')
	->addTrait(new BlockTrait(TraitId::MULTI_BLOCK, new TraitState('multi_block_part'), 0.0, 'up', 2))
	->addComponent(new PlacementFilterBlockComponent([new PlacementCondition([PlacementFace::UP], ['minecraft:stone'])]))
	->register(false)->paletteBlock('traittest:multi_filtered');
$mw = new PlacementTestWorld();
$mw->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
$tx = $multiFiltered->asItem()->getPlacementTransaction($mw->getBlockAt(0, 1, 0), $mw->getBlockAt(0, 0, 0), Facing::UP, new Vector3(0.5, 1.0, 0.5));
if ($tx === null || iterator_count($tx->getBlocks()) !== 2) {
	throw new RuntimeException('Multi-block placement on valid stone support failed');
}
foreach ($tx->getBlocks() as [$x, $y, $z, $b]) {
	$mw->setBlockAt($x, $y, $z, $b);
}
$mw->setBlockAt(0, 0, 0, VanillaBlocks::AIR());
$mw->getBlockAt(0, 1, 0)->onNearbyBlockChange();
if ($mw->broken !== [[0, 1, 0, 1]] || $mw->getBlockAt(0, 2, 0)->getTypeId() !== VanillaBlocks::AIR()->getTypeId()) {
	throw new RuntimeException('Multi-block did not cleanly break both parts with a single drop');
}
echo "OK   permutation filter neighbour breaks and multi-block support cleanup\n";

$invalid = [
	'65 conditions' => static fn () => new PlacementFilterBlockComponent(array_fill(0, 65, new PlacementCondition(['up']))),
	'65 block filters' => static fn () => new PlacementFilterBlockComponent([new PlacementCondition(['up'], array_fill(0, 65, 'minecraft:stone'))]),
	'connection type' => static fn () => new ConnectionRuleComponent('bogus'),
	'connection direction up' => static fn () => new ConnectionRuleComponent(enabledDirections: ['up']),
	'duplicate connection direction' => static fn () => new ConnectionRuleComponent(enabledDirections: ['north', 'north']),
	'support shape' => static fn () => new SupportBlockComponent('bogus'),
];
foreach ($invalid as $label => $make) {
	try {
		$make()->toNBT();
		throw new RuntimeException("Accepted invalid $label");
	} catch (InvalidArgumentException) {
	}
}
echo 'OK   ' . count($invalid) . " invalid component definitions rejected\n";

