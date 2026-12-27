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

namespace Nexly\Blocks\Redstone;

/**
 * Implement this on a PocketMine Entity with a minecart network ID to handle Nexly activator rails.
 */
interface MinecartActivatorTarget
{
	/**
	 * Called at most once per server tick while the cart is on the rail, for either power state.
	 * Apply effects appropriate to the cart type. Repeated calls on consecutive ticks are expected.
	 * Leaving the rail does not generate an additional call.
	 */
	public function onNexlyActivatorRail(NexlyActivatorRail $rail, bool $powered) : void;
}
