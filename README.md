<h1 align="center">
    <img src="https://github.com/Zwuiix-cmd/Nexly/blob/595046fc2733880a9f69876e5a3221ba1fcea962/icon.png?raw=true" alt="Logo Nexly" width="150" />
    <br>
    Nexly
</h1>

<p align="center">
    <a><img src="https://img.shields.io/badge/php-^8.4.0-informational" alt="Version"></a>
    <a href="https://github.com/Zwuiix-cmd/Nexly/releases/latest"><img alt="GitHub release (latest SemVer)" src="https://img.shields.io/github/v/release/Zwuiix-cmd/Nexly?label=release&sort=semver"></a>
    <a href="https://discord.gg/KCm6rUFXbJ"><img src="https://img.shields.io/badge/Discord-Join-7289da?logo=discord&logoColor=white" alt="Discord"></a>
</p>

<p align="center">
    <a href="https://github.com/Zwuiix-cmd/Nexly/graphs/contributors">
        <img src="https://contrib.rocks/image?repo=Zwuiix-cmd/Nexly&max=500" alt="Contributors" />
    </a>
</p>

---

**Nexly** is a framework designed to make creating custom blocks and items on [PocketMine-MP](https://github.com/pmmp/pocketmine-mp) as simple as possible.

The classic approach forces you to manually build NBT trees and assemble Bedrock client `components` yourself. Nexly completely automates this process to provide you with a clean, object-oriented PHP API.

Inside a `BlockRegistryEvent` listener, a custom stair takes one call:

```php
$ev->register("nexly:ruby_stair", static fn(int $id) => new Stair(
    new BlockIdentifier($id),
    "Ruby Stair",
    new BlockTypeInfo(BlockBreakInfo::pickaxe(5.0, ToolTier::IRON, 30.0))
));
```

Nexly handles its directions, corners and client components. See the [Quick Start](#quick-start) for a complete plugin, or ask in [Discussions](https://github.com/Zwuiix-cmd/Nexly/discussions).

**How does it work?**
The process boils down to a simple declaration. You register the type of item or block you want to create via a PHP class. The framework then takes care of generating, formatting, and automatically assigning all the necessary `components` in the background.

**What this means for you:**

* **Zero manual NBT:** No more struggling with complex configurations, traits, or `permutations`.
* **Seamless Component management:** You barely have to touch `components` anymore. The tool handles the translation between your code and what the game expects.
* **Focus on the essentials:** You enjoy a clean codebase, allowing you to dedicate your time to what really matters: developing your server's gameplay.

## Why choose Nexly?

### Features

| Feature             | Nexly  | Symply | Customies |
|:--------------------|:------:|:------:|:---------:|
| **Block Traits**    | **✅** | **✅** |  **❌**   |
| **Block Tags**      | **✅** | **✅** |  **❌**   |
| **Item Legacy**     | **✅** | **❌** |  **❌**   |
| **Item DataDriven** | **✅** | **✅** |  **✅**   |

#### Item Legacy

While other frameworks only support `DataDriven` items, Nexly goes a step further by also supporting `Item Legacy`.

**Why does this matter?**
Currently, purely `DataDriven` items suffer from a notorious **Bedrock** client bug: the swing/hit animation often glitches or doesn't play at all when hitting entities. By allowing you to use `Item Legacy`, Nexly completely bypasses this issue. Your custom weapons and tools will have smooth, `vanilla-like` animations, offering a flawless combat experience for your players.

### Components
| Type      | Nexly  | Symply | Customies |
|:----------|:------:|:------:|:---------:|
| **Block** | **41** |   13   |    12     |
| **Item**  | **58** |   32   |    33     |

### Supported Block Types

Creating complex directional blocks like **Stairs**, **Slabs**, or **Fences** is traditionally a nightmare involving dozens of `permutations`, rotation math, and connection logic.

While other frameworks leave you alone in the dark to figure out this logic yourself, Nexly brings all these complex geometries **out of the box**. Just register your `Stair`, and the framework automatically calculates all its facing directions and shapes.

| Category | Examples | Nexly | Symply | Customies |
| --- | --- | --- | --- | --- |
| **Complex Geometries** | `Stair`, `Slab`, `Fence`, `Wall` | **✅** | **❌** | **❌** |
| **Advanced Utilities** | `Furnace`, `Hopper`, `Lever` | **✅** | **❌** | **❌** |
| **Advanced Nature** | `Wood`, `Leaves`, `Flower`, `Cactus` | **✅** | **❌** | **❌** |
| **Advanced Growth** | `NetherWart`, `Sapling` | **✅** | **❌** | **❌** |
| **Basic Farming** | `Crops/Ageable` | **✅** | **✅** | **❌** |
| **Basic Interactables** | `Door` | **✅** | **✅** | **❌** |

**Built-in block mappings**

`Stair`, `Slab`, `Wall`, `Fence`, `FenceGate`, `Glass`, `GlassPane`, `Door`, `Trapdoor`, `Lever`, `Furnace`, `Hopper`, `Ladder`, `Crops/Ageable`, `NetherWart`, `Wood`, `Leaves`, `Sapling`, `Farmland`, `GrassPath`, `Flower`, `Cactus`, `Slime`, `Colored`, `Anvil`, `Bell`, `BrewingStand`, `Button`, `Campfire`, `Candle`, `DoublePlant`, `EndRod`, `FloorSign`, `FlowerPot`, `HeadBlock`, `Lantern`, `PressurePlate`, `Rail`, `RedstoneWire`, `RedstoneRepeater`, `RedstoneComparator`, `Torch` and `WallSign`.

---

## Installation

Nexly operates as a core framework. It must be installed on your server as a plugin, and required in your project as a dependency.

### 1. Server Installation
Download the latest `Nexly.phar` from the [Releases](https://github.com/Zwuiix-cmd/Nexly/releases) and place it inside your server's `plugins/` directory.

### 2. Developer Setup
To access Nexly's API and register your custom items/blocks in your own plugin, require it via Composer:

```bash
composer require zwuiix-cmd/nexly
```

## Quick Start

Forget about NBT compounds and client components. Nexly leverages PMMP's native ecosystem to make registration a breeze.

### Creating a Custom Crop (🥕)
Because Nexly handles all the complex `traits` and `components`, you can simply extend standard PMMP logic. Here, the framework automatically manages the growth stages!
```php
use pocketmine\item\Item;
use pocketmine\block\Carrot;
use pocketmine\block\utils\FortuneDropHelper;
use Nexly\Blocks\LegacyItemBlockTrait;

class RubyCarrot extends Carrot
{
    use LegacyItemBlockTrait;
    
    /**
     * @param Item $item
     * @return array
     */
    public function getDropsForCompatibleTool(Item $item) : array
    {
        return [
            $this->asItem()->setCount(
                $this->age >= self::MAX_AGE ? FortuneDropHelper::binomial($item, 1) : 1
            )
        ];
    }
}
```

### Registering Items & Blocks
Listen to Nexly's events and register your classes. Notice how you don't need to pass any geometry or permutation logic for complex blocks like Slab, Stair, or FenceGate.
```php
use pocketmine\plugin\PluginBase;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\block\Anvil;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\FenceGate;
use pocketmine\block\Slab;
use pocketmine\block\Stair;
use pocketmine\block\utils\WoodType;
use pocketmine\block\VanillaBlocks;
use Nexly\Blocks\Vanilla\NexlyFence;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockTypeInfo;
use pocketmine\item\ToolTier;
use Nexly\Events\NexlyEventManager;
use Nexly\Events\Impl\ItemRegistryEvent;
use Nexly\Events\Impl\BlockRegistryEvent;

class MainExample extends PluginBase
{
    protected function onLoad(): void
    {
        // 1. Registering an Item
        NexlyEventManager::getInstance()->listen(ItemRegistryEvent::class, static function (ItemRegistryEvent $ev): void {
            $ev->register("nexly:ruby", new Item(new ItemIdentifier(ItemTypeIds::newId()), "Ruby"));
        });

        // 2. Registering Blocks (Solid, Crops, and Complex Geometries)
        NexlyEventManager::getInstance()->listen(BlockRegistryEvent::class, static function (BlockRegistryEvent $ev): void {
            $breakInfo = static fn() => new BlockTypeInfo(BlockBreakInfo::pickaxe(5.0, ToolTier::IRON, 30.0));

            $ev->register("nexly:anvil", static fn(int $id) => new Anvil(
                new BlockIdentifier($id), "Anvil", new BlockTypeInfo(VanillaBlocks::ANVIL()->getBreakInfo())
            ));
            $ev->register("nexly:ruby_carrot", static fn(int $id) => new RubyCarrot(new BlockIdentifier($id), "Ruby Carrot", $breakInfo()));
            $ev->register("nexly:ruby_block", static fn(int $id) => new Block(new BlockIdentifier($id), "Ruby Block", $breakInfo()));
            $ev->register("nexly:ruby_slab", static fn(int $id) => new Slab(new BlockIdentifier($id), "Ruby Slab", $breakInfo()));
            $ev->register("nexly:ruby_stair", static fn(int $id) => new Stair(new BlockIdentifier($id), "Ruby Stair", $breakInfo()));
            $ev->register("nexly:ruby_fence", static fn(int $id) => new NexlyFence(new BlockIdentifier($id), "Ruby Fence", $breakInfo()));
            $ev->register("nexly:ruby_fence_gate", static fn(int $id) => new FenceGate(new BlockIdentifier($id), "Ruby Fence", $breakInfo(), WoodType::OAK));
        });
    }
}
```

## Resource Pack & Textures

Nexly builds a resource pack from `resources/pack` at startup. The PHAR includes the models and atlas aliases. Keep network block ID hashes enabled in PocketMine. An installed pack with the same UUID and an equal or newer version takes precedence. Remove stale copies when testing local changes.

For original textures, supply the matching names in your own higher priority pack. Cross plants and saplings reuse their terrain atlas entry when carried. A custom furnace uses `_side`, `_top`, `_front_on` and `_front_off`. Logs use `_side` and `_top` for both identifiers. Double plants use `_bottom` and `_top`. For player heads, set `skinTexture: true` on `HeadBlock` for a 64 by 64 skin. The default expects a single tile.

The anvil example registers `nexly:anvil`, `nexly:chipped_anvil` and `nexly:damaged_anvil`. Other anvil names get `_chipped` and `_damaged` suffixes. Doors and double plants use `minecraft:multi_block_part` and read legacy `upper_block_bit` saves. Register the unoxidized, unwaxed copper door, trapdoor or lantern once. Nexly adds the remaining seven combinations. Use `NexlyWheat` to keep a custom seed ID. A sign factory must return its own placement item from the callback. Copying PocketMine’s vanilla callback gives the player a vanilla sign.

Doors, torches, ladders, rails and other blocks with flat icons keep their native PocketMine `ItemBlock` and the matching block runtime ID. Leave `asItem()` inherited for those blocks. `setItemIcon()` takes a **terrain atlas** key and configures `minecraft:item_visual` on the block. The shared carried model requests that texture for the inventory and both hands. The pack provides `nexly_item_wooden_door` for the oak door and reuses `torch_on` for a regular torch. A custom icon requires a terrain atlas entry in the consuming pack.

Azaleas keep an ItemBlock and use a three-dimensional canopy over a crossed stem. Supply the stem texture under the block's terrain key. The canopy uses the vanilla azalea side and top keys. The flowering prototype or a path ending in `flowering_azalea` selects flowering leaves. Stair inventory orientation is set by the geometry's `gui` transform. Changing this transform leaves placement and hand rotations intact.

For standalone data-driven items, `ItemBlockVisual` requests the associated model and an explicit `IconProperty` overrides it. The optional components `SeedItemComponent`, `CameraItemComponent`, `BlockItemComponent`, `FoilItemComponent`, `StackedByDataItemComponent` and `UseDurationItemComponent` serialize the corresponding network tags. Their presence does not implement server gameplay.

## Placement and server behaviour

For an exact PocketMine `Opaque` prototype with no state descriptors or codec, add traits to the builder before registration. Nexly derives the server state from the selected traits. Subclasses and builders with an explicit codec keep responsibility for their own behaviour. The trait state product must fit the PocketMine block state bit budget.

```php
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Items\Creative\CreativeInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;
use pocketmine\block\VanillaBlocks;
use pocketmine\inventory\CreativeCategory;

$builder = NexlyBlocks::buildComplex('example:column', static fn(int $id) => new Opaque(
    new BlockIdentifier($id), 'Column', new BlockTypeInfo(VanillaBlocks::STONE()->getBreakInfo())
), new CreativeInfo(CreativeCategory::NATURE));
$builder->addTrait(new BlockTrait(
    TraitId::MULTI_BLOCK, new TraitState('multi_block_part'),
    multiBlockDirection: 'up', multiBlockParts: 3
));
$builder->register();
```

Use the terrain key `column` in the project pack. The structure occupies three cells. Placement checks every cell, failure consumes nothing and only part zero supplies the drop. A horizontal structure follows the cardinal direction when both traits are present. See [the executable examples](tests/placement.php) for facing, sixteen rotations, face, half, connections and corners. Tag filters accept `q.any_tag`, `q.all_tags`, their `query` aliases, parentheses and the boolean operators `!`, `&&`, `||` in that order of precedence. All branches must be valid. This covers the boolean expressions emitted by `MolangHelper::and()`, `or()` and `not()` with tag queries. Other Molang functions, comparisons and scripts are outside this resolver.

Exact PocketMine door and trapdoor prototypes use the built-in adapters. Iron responds to power. Wood and copper also support manual toggles, including while powered. The saved `nexly:powered` flag defaults to false for older saves. Loading also accepts older door and plant halves, stair and trapdoor direction and upside-down flags, and the previous double slab representation. Back up worlds before migration.

## Server rules for block states

The piston planner reads `minecraft:movable` and the water handlers read `minecraft:liquid_detection` from the serialized state. Nexly selects the correct palette entry for flattened IDs, such as a stripped log. For each component the last matching permutation that defines it wins. If none defines it, the base component applies. Generated permutations precede those added by the caller.

For example, on a single-cell block with the cardinal direction trait, make the north-facing state immovable and allow the other three states to be pushed. Add these rules before registration.

```php
use Nexly\Blocks\Components\MovableBlockComponent;
use Nexly\Blocks\Permutations\Permutation;

$builder->addComponent(new MovableBlockComponent('push'))
    ->addPermutation(
        Permutation::create("q.block_state('minecraft:cardinal_direction') == 'north'")
            ->addComponent(new MovableBlockComponent('immovable'))
    );
```

Multi-block structures require a base movement type of `popped` or `immovable`. Defining a movement component in a multi-block permutation is invalid, including on extra palette entries.

The server accepts `q.block_state` and `query.block_state`, numbers, booleans, quoted state values, comparisons, arithmetic, boolean operators, conditionals and the math functions listed in [StateCondition](src/Blocks/Permutations/StateCondition.php). An invalid expression, unknown state or unsupported query makes the whole condition fail, even in a negated expression. The server does not run arbitrary Molang scripts. [The permutation tests](tests/permutations.php) cover the supported forms. The separate tag filter above is used for placement and corners.

## Waterlogged blocks

Adapted slabs, stairs, fences, panes, doors, trapdoors and campfires store water in Bedrock's second layer. By default they accept a source on placement or from a bucket and block incoming streams. A double slab is dry by default. An explicit `minecraft:liquid_detection` component takes priority. To let water flow through a compatible block while keeping its north face closed, add this component before registration.

```php
use Nexly\Blocks\Components\LiquidDetectionComponent;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\LiquidRule;
use Nexly\Blocks\Components\Types\LiquidTouchAction;

$builder->addComponent(new LiquidDetectionComponent([
    new LiquidRule(
        canContainLiquid: true,
        onLiquidTouches: LiquidTouchAction::NO_REACTION,
        stopsLiquidFlowingFromDirection: [Face::NORTH]
    )
]));
```

Nexly uses the first water rule in the selected component. Check `WaterCompatibility::canContain($block)` for the actual state. The deprecated `allowsWater($typeId)` only knows the base rule. A state change can drain a current while keeping a source. The campfire checks both the lit and extinguished states before accepting water.

For incoming water, `blocking` prevents entry. A compatible waterloggable block with `no_reaction` and containment enabled accepts a current in its second layer. For a breakable target, `popped` uses PocketMine's normal tool-free break path and `broken` runs block cleanup without requesting block drops. A block that requires a tool may yield nothing. Plugins and tiles can supply their own drops. See [the slab and campfire tests](tests/waterlogging.php).

Nexly checks both faces of each transfer. Directions must be members of `Face::ALL`. `WaterFlowListener` schedules water updates for wet blocks and adjacent streams that need access to the second layer. PocketMine handles more distant water. The flow checks downward paths, horizontal decay, source renewal and drainage. A cancelled `BlockSpreadEvent` or a concurrent change of the source or destination stops the transfer. Missing chunk boundaries are retried on load within the same world session. The pending queue is in memory.

Water in this layer applies PocketMine's fire extinguishing and fall-distance reset on contact. A submerged campfire declines ignition so the item can still interact with the adjacent cell. Use normal placement and break operations to retain water. Direct replacements by another plugin bypass break hooks. Player swimming, currents across layers, source mixing between distinct liquid types and exact client effects still need in-game verification.

## Redstone, pistons and anvils

Register repeater, comparator, wire, torch and rail prototypes through the block API. Preserve the prototype's tile class in `BlockIdentifier` for comparators and other tile-backed blocks. Register piston bases and their internal head together before the palette is applied.

```php
\Nexly\Blocks\Redstone\PistonRegistration::register(
    'example:piston', 'example:sticky_piston', 'example:piston_head'
);
```

The head has no item. After a two-tick delay the piston validates the blocks, then commits the move and emits a Bedrock sound. Unloaded or locked chunks, secondary water and unsupported tiles still prevent movement. The optional region check on `PistonPlanner` is available for callers that supply their own veto.

A piston head and pushed blocks displace entities using their collision shapes. Nexly combines contacts once per entity, clips against stationary terrain and updates the chunk index and ground contact. Horizontal strokes carry entities resting on the top surface of moving blocks. This includes ordinary containers. Extending slime sets the velocity on the piston axis to one block per tick while preserving transverse motion. Pass the runtime type of your custom honey block as `honeyTypeId` to `PistonRegistration::register` to configure adhesion independently from slime.

Container motion requires the prototype's exact PocketMine tile class in `BlockIdentifier`. Chests, trapped chests, barrels, hoppers, furnaces, blast furnaces, smokers and brewing stands use `push_pull` by default. An explicit `immovable` or `push` rule still applies. A moved double chest separates into two single chests and each half keeps its own inventory. Open inventories, missing or mismatched tiles, invalid chest pairs and unrepresentable inventory data prevent transfer. Other tile classes stay immovable.

Nexly stages a save and reload at the destination, compares the data and every occupied slot, then rebuilds the tile so its inventory listeners and scheduled updates point to the new coordinates. For a container stroke, chunk listeners receive one notification per affected cell after the blocks and inventories are consistent. A listener that breaks a block after commit owns that change. Restore logic covers interrupted writes in the same process. It cannot provide crash recovery between chunk saves. Recheck the PocketMine tile lifecycle and chunk callbacks on engine upgrades.

For PocketMine 5 the displacement adapter invokes the engine's protected `Entity::setPosition()` within the same world. Players receive a movement reset. This avoids closing their window or clearing their velocity and fall distance. Slime launch uses `setMotion()` and respects motion event cancellation. Recheck this adapter when changing the server version. The stroke has no intermediate moving-block animation. In a fully confined cell a large entity can overlap the piston plate. The engine handles subsequent collision and damage. Exact crushing behavior, rider physics and prediction on a connected client remain unverified.

### Custom hopper transfers

Register an exact `pocketmine\block\Hopper` prototype and keep `pocketmine\block\tile\Hopper::class` in its `BlockIdentifier`. Nexly applies `NexlyHopper` to this prototype. Subclasses retain their own update methods. The block keeps the standard block item, facing, collision boxes and five-slot inventory.

A scheduled update checks redstone before pushing one unit through the outlet and then trying to pull one from above. Either success starts an eight-game-tick transfer delay. An empty receiving hopper also waits eight game ticks, independent of the order in which the two positions tick. An externally powered hopper can still receive a push from its neighbour. Removing power allows it to resume once the delay has elapsed.

Chest pairs must be loaded and available on both sides. Barrels, shulker boxes, hopper inventories, furnace variants and brewing stands have explicit handling. Furnaces accept input from above and fuel from the sides. Extraction from below takes results or empty fuel buckets. Brewing stands use the server's ingredient recipes for top inputs, bottle slots and blaze powder from the side, and bottle slots for extraction. If there is no container above, a separate collection timer permits a dropped stack every eight ticks, including partial pickup when space is limited.

`TransferCooldown` is part of the PocketMine tile save data. Recheck the bound accessor on engine upgrades. Pistons carry the live collection timer across a stroke. Chunk unloads and restarts reset this separate collection timer. A pending world update at a replaced position may run during the replacement tick. The adapter accepts chest and hopper minecarts as described below. Composters and chiseled bookshelves remain outside its scope. Run `php tests/hopper.php` for slot, capacity, listener and broadcast failure cases.

### Custom redstone components

For an ordinary block, add a `RedstoneProducerBlockComponent` to the builder or to a permutation. The server reads the effective palette entry for the current state. An empty face list disconnects every side. A connected side may still have level zero. The optional strong face powers one adjacent conductor. When `transformRelative` is true the selected transformation rotates both kinds of faces, in X, Y, Z order.

```php
use Nexly\Blocks\Components\RedstoneConductivityBlockComponent;
use Nexly\Blocks\Components\RedstoneConsumerBlockComponent;
use Nexly\Blocks\Components\RedstoneProducerBlockComponent;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Events\Impl\RedstoneUpdateEvent;
use Nexly\Events\NexlyEventManager;

// Configure these two builders during BlockRegistryEvent, before registration.
$source->addComponent(new RedstoneProducerBlockComponent(11, [Face::EAST], Face::EAST, transformRelative: true));
$receiver->addComponent(new RedstoneConductivityBlockComponent(redstoneConductor: true))
    ->addComponent(new RedstoneConsumerBlockComponent(minPower: 6, propagatesPower: true));

NexlyEventManager::getInstance()->listen(RedstoneUpdateEvent::class, static function (RedstoneUpdateEvent $event) : void {
    $block = $event->getBlock();
    $level = $event->getPowerLevel();
    // Filter by block type or position before acting on the signal.
});
```

A plain custom opaque block is an insulator by default. A conductor can cut a diagonal wire even when its consumer stops transmission. A single slab carries the signal uphill. A merged slab conducts and carries dust both ways. Explicit conductivity takes precedence over these slab defaults.

Declare a consumer at the root. Its threshold filters events, including the initial sample on placement or chunk load. Set the minimum to zero to receive the falling edge at zero. Nexly suppresses repeated notifications for an unchanged state and level. Keep neighbour updates enabled when replacing a block. Direct chunk writes bypass these callbacks. When a neighbouring chunk loads or unloads, the server rechecks tracked components within two cells of the boundary. This covers a single intervening conductor without loading missing chunks.

The existing PocketMine emitter adapters use live block or tile data. The builder no longer assumes every powered device is a conductor or freezes an analog output at its initial level. Use [the rotation tests](tests/redstone_components.php) and [the circuit tests](tests/wire.php) when changing face or wire logic. See the Bedrock definitions of [producer](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/blockreference/examples/blockcomponents/minecraftblock_redstone_producer?view=minecraft-bedrock-stable), [consumer](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/blockreference/examples/blockcomponents/minecraftblock_redstone_consumer?view=minecraft-bedrock-stable) and [conductivity](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/blockreference/examples/blockcomponents/minecraftblock_redstone_conductivity?view=minecraft-bedrock-stable).

### Pressure plates and saved slab halves

The exact PocketMine stone, wood and weighted pressure plate prototypes use Nexly adapters. They keep the original activation interval, signal factor and native block item. A regular press writes `redstone_signal=1` on simple plates and powers the circuit at level 15. All non-zero saved values, including old 15 values, remain readable and round-trip exactly. Weighted plates output their actual level. Ten separate entities and a single stack of 64 items weigh differently.

The stone plate accepts living entities and the armor stand network type. All adapters ignore spectators, dead entities and entities being removed. The active plate checks occupants after 20 ticks for the default stone and wood prototypes, or 10 ticks for the weighted ones. Changes wake devices beyond the supporting solid. Cancelling a release leaves the plate active until a later check. A loaded active plate is checked again after the chunk loads.

Preserve the vanilla name or an ID ending in `polished_blackstone_pressure_plate` for the polished blackstone texture. PocketMine uses the same class for both stone variants. Weighted textures use the prototype's factor. Review the two private fields read by `PressurePlateSettings` on PocketMine upgrades. Run [the plate suite](tests/pressure_plates.php) to check registration, signal thresholds, entity eligibility and timing.

The adapted slabs retain both `minecraft:vertical_half` and `nexly:double`. Merging into an upper slab keeps the upper flag. Both full-block forms drop two base slabs with a compatible tool. An older save containing only the legacy value `double` loads as a lower-origin double slab.

### Redstone timing and rails

Repeaters stretch a one-game-tick input to 2, 4, 6 or 8 game ticks according to their delay. A side lock clears pending changes. Torch burnout tracks eight feedback shutdowns in a 60-game-tick window. A later neighbour change can restart the torch once the count falls below eight. An independent clock does not count as feedback. These timings are server regression targets. Verify them in the target Bedrock version before relying on precise timing.

Powered and detector rails recognize live minecart network types supplied by an entity plugin. A powered rail accelerates along its axis, can launch a parked cart away from a wall and brakes when unpowered. The entity plugin owns movement along the track, riders and cart-specific effects. Implement `Nexly\Blocks\Redstone\MinecartActivatorTarget` on the cart to receive `onNexlyActivatorRail($rail, $powered)` while it occupies an activator rail. Consecutive ticks may report the same state.

A detector powers ordinary redstone while occupied. It rechecks the occupied state every 20 game ticks. A comparator reads the current inventory signal independently, directly or through one conductor. A measurable target takes priority even when that conductor receives level 15. A normal cart gives the comparator zero. While the detector is powered, Nexly samples the current cart each tick and notifies the readers when the signal changes. A chunk loaded from disk schedules its saved active detectors again. A plugin that replaces a rail should keep neighbour updates enabled.

For chest and hopper minecarts, implement `pocketmine\inventory\InventoryHolder` on the entity. Use the corresponding Bedrock network ID and return the live server inventory. A custom hopper can load a cart intersecting its outlet cell and unload one in the cell above it. A block inventory has priority over a vehicle. An available storage cart above the hopper takes priority over loose items. With overlapping carts, Nexly uses the lowest eligible runtime ID as a proxy for creation order. This order may change on world reload. The entity plugin owns cart construction, movement, persistence, the hopper cart's own suction and activator effects. See `tests/rails.php` for direct, through-block and replacement checks.

`enable-anvil-transactions` is enabled by default for registered custom anvils. Disable it if another plugin handles these requests. Server checks cover renaming, repair, enchantment merging, material counts, XP and destination capacity. The listener accepts predicted outputs in `ItemStackRequestPacket` and embedded requests in `PlayerAuthInputPacket`. For an already open custom anvil it handles the embedded request at the current server position, before PocketMine processes movement and other actions from that packet. The listener removes only the handled request and its flag. Test this integration when changing the pinned protocol version. Coverage depends on the PocketMine item and enchantment registry.

For an exact PocketMine `Anvil` prototype, Nexly keeps the native falling entity, damage events, helmet calculation and drops. A fall of one block incurs no wear. Longer falls use PocketMine’s 5% per block roll. The last damage stage plays a break sound when it shatters. The falling entity still damages its target on that impact. The tests in `tests/anvil_request.php` cover the three wear stages and the one-block threshold.

An accepted repair, rename or enchantment merge rolls 12% wear for a player with finite resources. The transaction checks the workstation state and reach again after inventory and XP events. Slot listeners see the final inputs, output and XP together. If the repair breaks the anvil, the server confirms the result and rejects the remaining moves in the same request batch before PocketMine closes the temporary inventories at that position. Mining, falling or moving a custom anvil with a Nexly piston also closes its windows. Allow PocketMine’s evacuation transaction to complete. Cancelling it in another plugin can destroy the items held in temporary slots.

## Regression tests

Run `composer test` with development dependencies installed. The suite checks registration, legacy world states, traits, aliases, geometry and selection, item NBT, circuits, pistons, water layers and anvil requests. These tests use PHP, PocketMine codecs and simulated inputs. Client appearance, placement prediction, held poses, GUI interaction and effects still require in-game checks.

---

## Contributing
Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

## License
This project is licensed under the [Apache License 2.0](LICENSE).

---

<a href="https://www.star-history.com/?repos=Zwuiix-cmd%2FNexly%2CCustomiesDevs%2FCustomies%2CAID-LEARNING%2FSymplyPlugin&type=timeline&logscale=&legend=top-left">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://api.star-history.com/svg?repos=Zwuiix-cmd/Nexly,CustomiesDevs/Customies,AID-LEARNING/SymplyPlugin&type=Date&theme=dark" />
    <source media="(prefers-color-scheme: light)" srcset="https://api.star-history.com/svg?repos=Zwuiix-cmd/Nexly,CustomiesDevs/Customies,AID-LEARNING/SymplyPlugin&type=Date" />
    <img alt="Star History Chart" src="https://api.star-history.com/svg?repos=Zwuiix-cmd/Nexly,CustomiesDevs/Customies,AID-LEARNING/SymplyPlugin&type=Date" />
  </picture>
</a>
