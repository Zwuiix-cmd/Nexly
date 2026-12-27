<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\Redstone\PistonPlanner;
use pocketmine\block\Block;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;

function checkPiston(bool $result, string $message) : void
{
	if (!$result) {
		throw new RuntimeException($message);
	}
}

/** @param array<string, Block|null> $blocks */
function pistonReader(array $blocks) : Closure
{
	return static function (int $x, int $y, int $z) use ($blocks) : ?Block {
		$key = "$x:$y:$z";
		return array_key_exists($key, $blocks) ? $blocks[$key] : VanillaBlocks::AIR();
	};
}

$base = Vector3::zero();
$clear = static fn(AxisAlignedBB $box) : bool => false;
$stone = VanillaBlocks::STONE();
$slime = VanillaBlocks::SLIME();
$terracotta = VanillaBlocks::GLAZED_TERRACOTTA();
$head = VanillaBlocks::GOLD();
$honey = new Opaque(new BlockIdentifier(50000), 'Honey test prototype', new BlockTypeInfo(BlockBreakInfo::instant()));

$extend = static fn(array $blocks, ?Closure $occupied = null, int $facing = Facing::EAST) : ?array =>
	PistonPlanner::planExtension($base, $facing, pistonReader($blocks), $occupied ?? $clear, $honey->getTypeId());
$retract = static fn(array $blocks, bool $sticky = true, ?Closure $occupied = null) : ?array =>
	PistonPlanner::planRetraction($base, Facing::EAST, $sticky, $head, pistonReader($blocks), $occupied ?? $clear, $honey->getTypeId());

$plan = $extend([]);
checkPiston($plan !== null && $plan['head']['position']->equals(new Vector3(1, 0, 0)) && $plan['moves'] === [], 'Air allows an empty extension');
checkPiston($extend(['1:0:0' => null]) === null, 'Unavailable head position blocks extension');

$line = [];
for ($x = 1; $x <= 12; $x++) {
	$line["$x:0:0"] = $stone;
}
$plan = $extend($line);
checkPiston($plan !== null && count($plan['moves']) === 12, 'Exactly 12 blocks may move');
checkPiston($plan['moves'][0]['from']->equals(new Vector3(12, 0, 0)) && $plan['moves'][0]['to']->equals(new Vector3(13, 0, 0)), 'Moves are ordered farthest first');
checkPiston($extend($line + ['13:0:0' => $stone]) === null, 'Thirteen blocks refuse movement');
checkPiston($extend($line + ['13:0:0' => null]) === null, 'Unavailable destination cannot be overwritten');

$plan = $extend($line + ['13:0:0' => VanillaBlocks::DANDELION()]);
checkPiston($plan !== null && count($plan['moves']) === 12 && count($plan['popped']) === 1, 'Popped blocks do not count as moves');
checkPiston($plan['popped'][0]['position']->equals(new Vector3(13, 0, 0)), 'Plan reports the block to break');
$plan = $extend(['0:1:0' => $terracotta], facing: Facing::UP);
checkPiston($plan !== null && $plan['moves'][0]['to']->equals(new Vector3(0, 2, 0)), 'Push-only blocks can move vertically');
foreach ([VanillaBlocks::CHEST(), VanillaBlocks::BEDROCK(), VanillaBlocks::OBSIDIAN(), VanillaBlocks::CRYING_OBSIDIAN()] as $obstacle) {
	checkPiston($extend(['1:0:0' => $stone, '2:0:0' => $obstacle]) === null, 'Blocked by ' . $obstacle->getName());
}

$structure = [
	'0:0:0' => $stone,
	'1:0:0' => $slime,
	'1:0:1' => $slime,
	'1:1:0' => $stone,
	'1:1:1' => $stone,
	'1:0:-1' => $honey,
	'1:-1:0' => VanillaBlocks::CHEST(),
	'1:-1:1' => $terracotta
];
$plan = $extend($structure);
$customSlime = new \pocketmine\block\Slime(new BlockIdentifier(50001), 'Custom Slime', new BlockTypeInfo($slime->getBreakInfo()));
$mixed = $extend(['1:0:0' => $customSlime, '1:0:1' => $slime, '1:0:2' => $stone, '1:1:0' => $honey]);
checkPiston($mixed !== null && count($mixed['moves']) === 3, 'Custom slime adheres to vanilla slime and carries its branch');
checkPiston($plan !== null && count($plan['moves']) === 4 && $plan['popped'] === [], 'Slime follows its connected blocks without capturing its base, honey, tile or terracotta');
checkPiston($extend($structure + ['2:1:0' => VanillaBlocks::OBSIDIAN()]) === null, 'A branch cannot move into an obstacle');
checkPiston($extend($structure + ['2:1:0' => VanillaBlocks::CHEST()]) === null, 'An attached branch cannot overwrite a tile');
checkPiston($extend($structure + ['1:0:2' => null]) === null, 'Unavailable adjacent terrain keeps adhesion undecided');
$plan = $extend(['1:0:0' => $honey, '1:0:1' => $honey, '1:1:0' => $stone, '1:0:-1' => $slime]);
checkPiston($plan !== null && count($plan['moves']) === 3, 'Registered honey type adheres in the same pattern as slime');
$plan = $extend(['1:0:0' => $slime, '2:0:0' => $honey]);
checkPiston($plan !== null && count($plan['moves']) === 2, 'Slime can push honey in line');
checkPiston($extend(['1:0:0' => $stone, '2:0:0' => $slime] + array_combine(
	array_map(static fn(int $x) : string => "$x:0:0", range(3, 12)),
	array_fill(0, 10, $stone)
) + ['2:1:0' => $stone]) === null, 'Adhesive branches share the 12-block budget');

$occupied = static fn(AxisAlignedBB $box) : bool => $box->intersectsWith(new AxisAlignedBB(2.1, 0.1, 0.1, 2.8, 0.8, 0.8));
checkPiston($extend(['1:0:0' => $stone], $occupied) === null, 'Entity in a swept destination prevents movement');
checkPiston($extend([], static fn(AxisAlignedBB $box) : bool => $box->minX === 1.0) === null, 'The head cannot extend into an entity');
$highEntity = static fn(AxisAlignedBB $box) : bool => $box->intersectsWith(new AxisAlignedBB(2.1, 1.1, 0.45, 2.5, 1.3, 0.55));
checkPiston($extend(['1:0:0' => VanillaBlocks::OAK_FENCE()], $highEntity) === null, 'Collision includes the fence shape above its cell');

$blocks = ['1:0:0' => $head, '2:0:0' => $stone, '3:0:0' => $stone];
checkPiston($retract($blocks, false)['moves'] === [], 'A normal piston only retracts its head');
$plan = $retract($blocks);
checkPiston($plan !== null && count($plan['moves']) === 1 && $plan['moves'][0]['to']->equals(new Vector3(1, 0, 0)), 'Sticky piston pulls one ordinary block into the head cell');
checkPiston($retract($blocks, true, $occupied)['moves'] === [], 'An obstructed sticky piston still retracts without pulling');
checkPiston($retract(['1:0:0' => $head, '2:0:0' => $terracotta])['moves'] === [], 'Terracotta cannot be pulled');
checkPiston($retract(['1:0:0' => $head, '2:0:0' => VanillaBlocks::CHEST()])['moves'] === [], 'A tile cannot be pulled');
checkPiston($retract(['1:0:0' => VanillaBlocks::CHEST(), '2:0:0' => $stone]) === null, 'A missing head never permits removal of an unrelated block');
$plan = $retract(['1:0:0' => $head, '2:0:0' => $slime, '3:0:0' => $stone, '2:1:0' => $honey, '2:0:1' => $stone]);
checkPiston($plan !== null && count($plan['moves']) === 3 && $plan['popped'] === [], 'Adhesion applies to sticky retraction');
$plan = $retract(['1:0:0' => $head, '2:0:0' => $slime, '2:0:1' => $stone, '1:0:1' => VanillaBlocks::BEDROCK()]);
checkPiston($plan !== null && $plan['moves'] === [], 'A blocked branch retracts the head without partial moves');

// Registered components must agree with the planner even for plain custom solids.
foreach (['immovable', 'popped', 'push', 'push_pull'] as $reaction) {
	$id = "pistontest:$reaction";
	$builder = \Nexly\Blocks\NexlyBlocks::buildComplex($id, static fn(int $id) : Opaque => new Opaque(
		new BlockIdentifier($id), 'Test movement', new BlockTypeInfo(BlockBreakInfo::instant())
	));
	$builder->addComponent(new \Nexly\Blocks\Components\MovableBlockComponent($reaction, $reaction === 'push_pull' ? 'same' : null));
	$test = $builder->register(false)->paletteBlock($id);
	$plan = $extend(['1:0:0' => $test, '1:1:0' => $stone]);
	checkPiston(match ($reaction) {
		'immovable' => $plan === null,
		'popped' => $plan !== null && count($plan['popped']) === 1 && $plan['moves'] === [],
		'push' => $plan !== null && count($plan['moves']) === 1 && $retract(['1:0:0' => $head, '2:0:0' => $test])['moves'] === [],
		'push_pull' => $plan !== null && count($plan['moves']) === 2,
	}, "Explicit $reaction component must govern piston movement");
}

// Movement permutations follow the state of each block; north inherits the immovable base.
$id = 'pistontest:state_movement';
$builder = \Nexly\Blocks\NexlyBlocks::buildComplex($id, static fn(int $id) : Opaque => new Opaque(
	new BlockIdentifier($id), 'Test state movement', new BlockTypeInfo(BlockBreakInfo::instant())
));
$builder->addTrait(new \Nexly\Blocks\Traits\BlockTrait(\Nexly\Blocks\Traits\TraitId::PLACEMENT_DIRECTION, new \Nexly\Blocks\Traits\TraitState('cardinal_direction')));
$builder->addComponent(new \Nexly\Blocks\Components\MovableBlockComponent('immovable'));
$direction = "q.block_state('minecraft:cardinal_direction')";
foreach ([
	["$direction != 'north'", 'push_pull', 'same'],
	["$direction == 'east'", 'push', null],
	["$direction == 'south'", 'popped', null],
] as [$condition, $reaction, $sticky]) {
	$builder->addPermutation(\Nexly\Blocks\Permutations\Permutation::create($condition)
		->addComponent(new \Nexly\Blocks\Components\MovableBlockComponent($reaction, $sticky)));
}
// A later matching permutation without movable must not erase the movement rules.
$builder->addPermutation(\Nexly\Blocks\Permutations\Permutation::create('1.0')
	->addComponent(new \Nexly\Blocks\Components\FrictionBlockComponent(0.4)));
$prototype = $builder->register(false)->paletteBlock($id);

$verify = static function (Block $test, string $value) use ($extend, $retract, $head, $stone) : void {
	$pushed = $extend(['1:0:0' => $test, '1:1:0' => $stone]);
	$pulled = $retract(['1:0:0' => $head, '2:0:0' => $test, '2:1:0' => $stone]);
	checkPiston(match ($value) {
		'west' => $pushed !== null && count($pushed['moves']) === 2 && $pulled !== null && count($pulled['moves']) === 2,
		'east' => $pushed !== null && count($pushed['moves']) === 1 && $pushed['popped'] === [] && $pulled !== null && $pulled['moves'] === [],
		'south' => $pushed !== null && $pushed['moves'] === [] && count($pushed['popped']) === 1 && $pulled !== null && $pulled['moves'] === [] && $pulled['popped'] === [],
		'north' => $pushed === null && $pulled !== null && $pulled['moves'] === [] && $pulled['popped'] === [],
	}, "Movement permutation for $value is wrong");
};
foreach ([['west', 'east', 'south', 'north'], ['north', 'south', 'east', 'west'], ['east', 'north', 'west', 'south']] as $order) {
	$states = [];
	foreach ($order as $value) {
		$states[$value] = clone $prototype;
		$states[$value]->setTraitState('minecraft:cardinal_direction', $value);
		$verify($states[$value], $value);
	}
	foreach ($states as $value => $state) {
		$verify($state, $value);
	}
	$reused = clone $prototype;
	foreach ($order as $value) {
		$reused->setTraitState('minecraft:cardinal_direction', $value);
		$verify($reused, $value);
	}
}

echo "OK   piston movement budget, adhesion, collisions, tile safety and retraction\n";
echo "OK   piston movement permutations follow each block state\n";
