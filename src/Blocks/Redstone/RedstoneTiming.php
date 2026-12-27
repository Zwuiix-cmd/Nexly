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

use pocketmine\block\Block;
use pocketmine\block\DetectorRail;
use pocketmine\block\PressurePlate;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneTorch;
use pocketmine\world\World;
use WeakMap;
use function array_shift;
use function count;
use function max;

/**
 * Transient circuit state. Block instances are cloned between successive world updates.
 */
final class RedstoneTiming
{
	private const WINDOW = 60;
	private const BURNOUT_COUNT = 8;

	/** @var WeakMap<World, array{nextSweep: int, cells: array<int, self>}>|null */
	private static ?WeakMap $worlds = null;

	/** @var list<int> */
	private array $feedback = [];
	private ?int $due = null;
	private ?int $cartSignal = null;
	private ?int $plateState = null;

	private function __construct(private int $type, private int $facing, private int $lastTick) {}

	public static function at(RedstoneRepeater|RedstoneTorch|DetectorRail|PressurePlate $block) : self
	{
		$pos = $block->getPosition();
		$world = $pos->getWorld();
		$now = $world->getServer()->getTick();
		self::$worlds ??= new WeakMap();
		self::$worlds[$world] ??= ['nextSweep' => $now + self::WINDOW, 'cells' => []];
		$timers = &self::$worlds[$world];
		if ($now >= $timers['nextSweep']) {
			// Scheduled updates for unloaded chunks are skipped by the world.
			foreach ($timers['cells'] as $hash => $timer) {
				if ($now - max($timer->lastTick, $timer->due ?? 0) > self::WINDOW) {
					unset($timers['cells'][$hash]);
				}
			}
			$timers['nextSweep'] = $now + self::WINDOW;
		}
		$key = World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		$cell = $timers['cells'][$key] ?? null;
		$facing = ($block instanceof DetectorRail || $block instanceof PressurePlate) ? 0 : $block->getFacing();
		if ($cell === null || $cell->type !== $block->getTypeId() || $cell->facing !== $facing) {
			$cell = $timers['cells'][$key] = new self($block->getTypeId(), $facing, $now);
		}
		$cell->lastTick = $now;
		return $cell;
	}

	public static function forget(RedstoneRepeater|RedstoneTorch|DetectorRail|PressurePlate $block) : void
	{
		$pos = $block->getPosition();
		if (isset(self::$worlds[$pos->getWorld()])) {
			$timers = &self::$worlds[$pos->getWorld()];
			unset($timers['cells'][World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ())]);
		}
	}

	public function schedule(RedstoneRepeater|PressurePlate $block, int $delay) : bool
	{
		if ($this->due === null) {
			$this->plateState = $block instanceof PressurePlate ? $block->getStateId() : null;
			$this->due = $this->lastTick + $delay;
			$block->getPosition()->getWorld()->scheduleDelayedBlockUpdate($block->getPosition(), $delay);
			return true;
		}
		return false;
	}

	public function consume(RedstoneRepeater|PressurePlate $block) : bool
	{
		if ($this->due === null) {
			// A loaded active plate has no persisted timer. Recheck it immediately.
			return $block instanceof PressurePlate;
		}
		// An update left behind by a lock or replacement can run before the new deadline.
		$remaining = $this->due - $this->lastTick;
		if ($remaining > 0) {
			$block->getPosition()->getWorld()->scheduleDelayedBlockUpdate($block->getPosition(), $remaining);
			return false;
		}
		$this->due = null;
		return true;
	}

	/** @return class-string<DetectorRail|PressurePlate>|null Sensor removed without an onBreak callback. */
	public static function releaseSensor(Block $block) : ?string
	{
		$pos = $block->getPosition();
		$world = $pos->getWorld();
		if (!isset(self::$worlds[$world])) {
			return null;
		}
		$key = World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		$cell = self::$worlds[$world]['cells'][$key] ?? null;
		if ($cell === null) {
			return null;
		}
		if ($cell->cartSignal !== null) {
			if ($block instanceof NexlyDetectorRail && $block->getTypeId() === $cell->type && $block->isActivated()) {
				return null;
			}
			$removed = DetectorRail::class;
		} elseif ($cell->plateState !== null && $cell->plateState !== $block->getStateId()) {
			$removed = PressurePlate::class;
		} else {
			return null;
		}
		unset(self::$worlds[$world]['cells'][$key]);
		return $removed;
	}

	/** Only reconsider the ordinary redstone output at the end of each detection window. */
	public function detectorActive(bool $occupied, int $interval) : bool
	{
		if ($this->due === null || $this->lastTick >= $this->due) {
			$this->due = $occupied ? $this->lastTick + $interval : null;
		}
		return $this->due !== null;
	}

	public function cartSignalChanged(int $signal) : bool
	{
		$changed = $signal !== ($this->cartSignal ?? 0);
		$this->cartSignal = $signal;
		return $changed;
	}

	public function recordFeedback() : bool
	{
		$this->feedback[] = $this->lastTick;
		return $this->burnedOut();
	}

	public function burnedOut() : bool
	{
		while ($this->feedback !== [] && $this->lastTick - $this->feedback[0] >= self::WINDOW) {
			array_shift($this->feedback);
		}
		return count($this->feedback) >= self::BURNOUT_COUNT;
	}
}
