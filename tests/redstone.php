<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixtures/TickServer.php';

use Nexly\Blocks\Redstone\NexlyComparator;
use Nexly\Blocks\Redstone\NexlyRepeater;
use Nexly\Blocks\Redstone\Power;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;

final class DiodeTestWorld extends World
{
	private TickServer $clock;

	public function getServer() : TickServer { return $this->clock; }
	private ?int $scheduled = null;
	private array $neighbours = [];
	public array $writes = [];

	/** @var list<array{int,int,int}> */
	public array $notifications = [];

	public function notifyNeighbourBlockUpdate(Vector3 $pos) : void
	{
		$this->notifications[] = [$pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ()];
	}

	public function __construct(private Block $diode) { $this->clock = new TickServer(); }

	public function isLoaded() : bool { return true; }

	public function neighbour(int $facing, Block $block) : void
	{
		[$x, $y, $z] = Facing::OFFSET[$facing];
		$this->neighbours["$x:$y:$z"] = $block;
	}

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$block = $x === 0 && $y === 64 && $z === 0
			? clone $this->diode
			: clone ($this->neighbours[$x . ':' . ($y - 64) . ':' . $z] ?? VanillaBlocks::AIR());
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function diode() : Block
	{
		return $this->getBlockAt(0, 64, 0);
	}

	public function setBlock(Vector3 $pos, Block $block, bool $update = true) : void
	{
		$this->diode = clone $block;
		$this->writes[] = $update;
	}

	public function scheduleDelayedBlockUpdate(Vector3 $pos, int $delay) : void
	{
		$this->scheduled ??= $this->clock->tick + $delay;
	}

	public function advance(int $ticks) : void
	{
		$end = $this->clock->tick + $ticks;
		while ($this->scheduled !== null && $this->scheduled <= $end) {
			$this->clock->tick = $this->scheduled;
			$this->scheduled = null;
			$this->diode()->onScheduledUpdate();
		}
		$this->clock->tick = $end;
	}

	public function hasScheduledUpdate() : bool
	{
		return $this->scheduled !== null;
	}
}

function checkRedstone(bool $condition, string $message) : void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function prototypeInfo(Block $prototype) : BlockTypeInfo
{
	return new BlockTypeInfo($prototype->getBreakInfo(), $prototype->getTypeTags(), $prototype->getEnchantmentTags());
}

$nativeRepeater = VanillaBlocks::REDSTONE_REPEATER();
$repeater = new NexlyRepeater($nativeRepeater->getIdInfo(), $nativeRepeater->getName(), prototypeInfo($nativeRepeater));
$repeater->setFacing(Facing::NORTH)->setDelay(3);
$nativeRepeater->setFacing(Facing::NORTH)->setDelay(3);
checkRedstone($repeater->getStateId() === $nativeRepeater->getStateId(), 'Repeater state identity');
$world = new DiodeTestWorld($repeater);
$world->neighbour(Facing::DOWN, VanillaBlocks::STONE());
$world->neighbour(Facing::SOUTH, VanillaBlocks::REDSTONE());
$world->neighbour(Facing::EAST, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
checkRedstone(!$world->hasScheduledUpdate() && !$world->diode()->isLocked(), 'Front and side blocks cannot power or lock repeater');
$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
$world->advance(5);
checkRedstone(!$world->diode()->isPowered(), 'Repeater must wait six game ticks');
$world->diode()->onNearbyBlockChange();
$world->advance(1);
checkRedstone($world->diode()->isPowered() && !$world->hasScheduledUpdate(), 'Repeater has no steady-state polling');
checkRedstone($world->notifications === [[0, 64, 1]], 'Changing output must notify blocks around the solid in front');
checkRedstone(Power::output($world->diode(), Facing::SOUTH) === 15 && Power::output($world->diode(), Facing::NORTH) === 0, 'Repeater output is directional');

$sideDiode = VanillaBlocks::REDSTONE_REPEATER()->setPowered(true);
$world->neighbour(Facing::EAST, $sideDiode->setFacing(Facing::NORTH));
$world->diode()->onNearbyBlockChange();
checkRedstone(!$world->diode()->isLocked(), 'A perpendicular side source does not lock the repeater');
$world->neighbour(Facing::EAST, $sideDiode->setFacing(Facing::EAST));
$world->diode()->onNearbyBlockChange();
checkRedstone($world->diode()->isLocked() && $world->writes === [true, false], 'Latch changes do not notify output neighbours');
$world->neighbour(Facing::NORTH, VanillaBlocks::AIR());
$world->diode()->onNearbyBlockChange();
$world->advance(20);
checkRedstone($world->diode()->isPowered() && !$world->hasScheduledUpdate(), 'A locked repeater holds its output');
$world->neighbour(Facing::EAST, VanillaBlocks::AIR());
$world->diode()->onNearbyBlockChange();
$world->advance(5);
checkRedstone(!$world->diode()->isLocked() && $world->diode()->isPowered(), 'Unlock starts the configured delay');
$world->advance(1);
checkRedstone(!$world->diode()->isPowered(), 'Repeater turns off after the falling-edge delay');
checkRedstone($world->notifications === [[0, 64, 1], [0, 64, 1]], 'Unlock alone must not notify the conductor');

$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
$world->advance(2);
$world->neighbour(Facing::EAST, $sideDiode);
$world->diode()->onNearbyBlockChange();
$world->advance(4);
checkRedstone($world->diode()->isLocked() && !$world->diode()->isPowered(), 'A newly locked repeater suppresses its pending transition');

// A short positive pulse survives a long delay. A shorter negative gap must not flicker.
foreach (range(1, 4) as $delay) {
	$period = 2 * $delay;
	$world = new DiodeTestWorld((clone $repeater)->setDelay($delay));
	$world->neighbour(Facing::DOWN, VanillaBlocks::STONE());
	$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
	$world->diode()->onNearbyBlockChange();
	$world->advance(1);
	$world->neighbour(Facing::NORTH, VanillaBlocks::AIR());
	$world->diode()->onNearbyBlockChange();
	$world->advance($period - 2);
	checkRedstone(!$world->diode()->isPowered(), "Delay $delay changed the output too soon");
	$world->advance(1);
	checkRedstone($world->diode()->isPowered(), "Delay $delay lost the rising edge");
	$world->advance($period - 1);
	checkRedstone($world->diode()->isPowered(), "Delay $delay did not stretch a short pulse");
	$world->advance(1);
	checkRedstone(!$world->diode()->isPowered() && !$world->hasScheduledUpdate(), "Delay $delay retained a falling edge");

	$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
	$world->diode()->onNearbyBlockChange();
	$world->advance($period);
	$world->neighbour(Facing::NORTH, VanillaBlocks::AIR());
	$world->diode()->onNearbyBlockChange();
	$world->advance(1);
	$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
	$world->diode()->onNearbyBlockChange();
	$world->advance(2 * $period);
	checkRedstone($world->diode()->isPowered() && !$world->hasScheduledUpdate(), "Delay $delay emitted a transient gap");
}

// An old scheduled callback cannot bypass the full delay after unlocking.
$world = new DiodeTestWorld($repeater);
$world->neighbour(Facing::DOWN, VanillaBlocks::STONE());
$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
$world->advance(2);
$world->neighbour(Facing::EAST, $sideDiode);
$world->diode()->onNearbyBlockChange();
$world->advance(1);
$world->neighbour(Facing::EAST, VanillaBlocks::AIR());
$world->diode()->onNearbyBlockChange();
$world->advance(5);
checkRedstone(!$world->diode()->isPowered(), 'A stale callback powered a newly unlocked repeater early');
$world->advance(1);
checkRedstone($world->diode()->isPowered(), 'Unlock lost a pending edge');

$world = new DiodeTestWorld($repeater);
$world->neighbour(Facing::DOWN, VanillaBlocks::STONE());
$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
$world->advance(1);
$world->neighbour(Facing::NORTH, VanillaBlocks::AIR());
$world->setBlock(new Vector3(0, 64, 0), $repeater);
$world->diode()->onPostPlace();
$world->advance(12);
checkRedstone(!$world->diode()->isPowered() && $world->writes === [true], 'A new placement inherited a pending pulse');
echo "OK   four pulse widths, short negative gaps, lock cancellation and replacement\n";

$nativeComparator = VanillaBlocks::REDSTONE_COMPARATOR();
$comparator = new NexlyComparator($nativeComparator->getIdInfo(), $nativeComparator->getName(), prototypeInfo($nativeComparator));
$comparator->setFacing(Facing::EAST);
$nativeComparator->setFacing(Facing::EAST);
checkRedstone($comparator->getStateId() === $nativeComparator->getStateId(), 'Comparator state identity');
$world = new DiodeTestWorld($comparator);
$world->neighbour(Facing::DOWN, VanillaBlocks::STONE());
$world->neighbour(Facing::EAST, VanillaBlocks::REDSTONE_WIRE()->setOutputSignalStrength(8));
$world->neighbour(Facing::SOUTH, VanillaBlocks::REDSTONE_WIRE()->setOutputSignalStrength(8));
$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE());
$world->diode()->onNearbyBlockChange();
$world->advance(1);
checkRedstone($world->diode()->getOutputSignalStrength() === 0, 'Comparator must wait two game ticks');
$world->advance(1);
checkRedstone($world->diode()->isPowered() && $world->diode()->getOutputSignalStrength() === 8, 'Equal strength passes in comparison mode');
checkRedstone(Power::output($world->diode(), Facing::WEST) === 8 && Power::output($world->diode(), Facing::EAST) === 0, 'Comparator output is directional');

$world->neighbour(Facing::SOUTH, VanillaBlocks::REDSTONE_WIRE()->setOutputSignalStrength(9));
$world->diode()->onNearbyBlockChange();
$world->advance(2);
checkRedstone(!$world->diode()->isPowered() && $world->diode()->getOutputSignalStrength() === 0, 'Higher side strength stops comparison output');

$world->diode()->onInteract(pocketmine\item\VanillaItems::AIR(), Facing::UP, new Vector3(0, 0, 0));
$world->neighbour(Facing::SOUTH, VanillaBlocks::REDSTONE_WIRE()->setOutputSignalStrength(5));
$world->neighbour(Facing::NORTH, VanillaBlocks::REDSTONE_WIRE()->setOutputSignalStrength(3));
$world->diode()->onNearbyBlockChange();
$world->advance(2);
checkRedstone($world->diode()->isSubtractMode() && $world->diode()->getOutputSignalStrength() === 3, 'Subtraction uses the maximum side signal');

$world->neighbour(Facing::SOUTH, VanillaBlocks::AIR());
$world->diode()->onNearbyBlockChange();
$world->advance(2);
checkRedstone($world->diode()->isPowered() && $world->diode()->getOutputSignalStrength() === 5, 'A strength-only change propagates');
$world->diode()->onNearbyBlockChange();
checkRedstone(!$world->hasScheduledUpdate(), 'Comparator has no steady-state polling');

echo "OK   repeater delay, direction and locking; comparator delay, comparison and subtraction\n";
