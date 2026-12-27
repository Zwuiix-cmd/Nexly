<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\Permutations\StateCondition;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;

$count = 0;
$check = static function (string $expression, bool $expected, array $states) use (&$count) : void {
	if (StateCondition::matches($expression, $states) !== $expected) {
		throw new RuntimeException("Expected " . var_export($expected, true) . " for: $expression");
	}
	++$count;
};

$states = [
	'on' => new ByteTag(1),
	'off' => new ByteTag(0),
	'n' => new IntTag(7),
	'neg' => new IntTag(-3),
	'zero' => new IntTag(0),
	'face' => new StringTag('North'),
	'digits' => new StringTag('2'),
	'nex:axis' => new StringTag('x'),
];

$cases = [
	// State queries, function name case, string value case
	["q.block_state('n') == 7", true],
	["query.block_state('n') == 7", true],
	["Q.BLOCK_STATE('n') == 7", true],
	["Query.Block_State('n') == 7", true],
	["q.block_state('nex:axis') == 'x'", true],
	["q.block_state('face') == 'North'", true],
	["q.block_state('face') == 'north'", false],
	["q.block_state('face') != 'north'", true],

	// Numeric strings stay strings
	["q.block_state('digits') == '2'", true],
	["q.block_state('digits') == '02'", false],
	["q.block_state('digits') == '2.0'", false],
	["q.block_state('digits') != '2.0'", true],

	// Truthiness and constants
	["q.block_state('on')", true],
	["q.block_state('off')", false],
	["!q.block_state('off')", true],
	["q.block_state('n')", true],
	["q.block_state('neg')", true],
	["q.block_state('zero')", false],
	['true', true],
	['false', false],
	['1', true],
	['0', false],
	['!false', true],
	["q.block_state('on') == true", true],
	["q.block_state('off') == false", true],

	// Comparisons
	["q.block_state('n') != 6", true],
	["q.block_state('n') != 7", false],
	["q.block_state('n') > 6", true],
	["q.block_state('n') >= 7", true],
	["q.block_state('n') < 7", false],
	["q.block_state('n') <= 7", true],

	// Precedence
	['!0 && 0', false],
	['!(0 && 0)', true],
	['1 || 0 && 0', true],
	['(1 || 0) && 0', false],
	['0 && 0 || 1', true],
	['0 && (0 || 1)', false],
	['0 == 2 > 3', true],
	['(0 == 2) > 3', false],
	['1 != 2 < 1', true],
	["((q.block_state('n') > 6) == true) && !(q.block_state('off'))", true],

	// Negatives and arithmetic
	["q.block_state('neg') == -3", true],
	["-q.block_state('neg') == 3", true],
	["q.block_state('neg') < -2", true],
	["q.block_state('n') - -3 == 10", true],
	["q.block_state('n') + 2 * 3 == 13", true],
	["(q.block_state('n') + 2) * 3 == 27", true],
	["q.block_state('n') - 2 - 1 == 4", true],
	["q.block_state('n') / 2 == 3.5", true],
	["q.block_state('n') + 1 > 7", true],

	// Math
	["math.mod(q.block_state('n'), 4) == 3", true],
	["MATH.MOD(q.block_state('n'), 7)", false],
	["math.mod(q.block_state('neg'), 2) == -1", true],
	["math.min(q.block_state('n'), 5) == 5", true],
	["Math.Min(q.block_state('neg'), 5) == -3", true],
	["math.clamp(q.block_state('n'), 0, 6) == 6", true],
	["math.clamp(q.block_state('n'), 8, 10) == 8", true],
	["math.clamp(q.block_state('n'), 0, 10) == 7", true],
	["math.min(math.mod(q.block_state('n'), 4), math.clamp(q.block_state('n'), 0, 2)) == 2", true],

	// A conditional may omit its false branch.
	['1 ? 1', true],
	['0 ? 1', false],
	['0.1 + 0.2 == 0.3', true],
	["q.block_state('digits') == 2", false],
	["math.max(math.pow(2, 3), math.ceil(7.7)) == 8", true],
	["math.floor(3.9) == math.abs(-3) && math.round(2.6) == 3", true],

	// Ternaries
	["q.block_state('on') ? 1 : 0", true],
	["q.block_state('off') ? 1 : 0", false],
	["(q.block_state('off') ? 2 : q.block_state('on') ? 3 : 4) == 3", true],
	["(q.block_state('on') ? q.block_state('off') ? 2 : 3 : 4) == 3", true],
	["(q.block_state('n') > 6 ? (q.block_state('neg') > 0 ? 'a' : 'b') : 'c') == 'b'", true],
	['0 || 1 ? 0 : 1', false],
];
foreach ($cases as [$expression, $expected]) {
	$check($expression, $expected, $states);
}

$invalid = [
	'', ' ', '()', '(1', '1)', '1 &&', '|| 1', '1 1', '1 & 1', '1 | 1', '1;', '1 ?', '1 : 0',
	"'unterminated", "q.block_state('on'", 'q.block_state()', "q.block_state('on',)", "q.block_state('on', 'off')",
	'q.block_state(on)', "q.block_state('missing')", "q.unknown('on')", "query.block_property('on')",
	'math.unknown(1)', 'math.min(1)', 'math.mod(1)', 'math.clamp(1, 2)', 'unknown',
	'math.random(0, 1)', 'math.random(1, 1) >= 0', 'math.random_integer(1, 1)',
	'v.x', 'variable.x', 't.x', 'temp.x', 'v.x = 1', 't.x = 1; return t.x;', "q.block_state('n') = 7", '$states',
];
foreach ($invalid as $expression) {
	$check($expression, false, $states);
	// Invalid input must reject the whole expression, not evaluate to a falsy operand.
	foreach (["!($expression)", "true || ($expression)", "($expression) || true", "true ? 1 : ($expression)"] as $wrapped) {
		$check($wrapped, false, $states);
	}
}

// Every boolean combination, checked against native PHP operators.
$logic = [
	'(A || B) && !C' => static fn (bool $a, bool $b, bool $c) : bool => ($a || $b) && !$c,
	'A || B && !C' => static fn (bool $a, bool $b, bool $c) : bool => $a || ($b && !$c),
	'!A && B || C' => static fn (bool $a, bool $b, bool $c) : bool => (!$a && $b) || $c,
	'!(A || B && C)' => static fn (bool $a, bool $b, bool $c) : bool => !($a || ($b && $c)),
	'A ? B : C' => static fn (bool $a, bool $b, bool $c) : bool => $a ? $b : $c,
];
for ($mask = 0; $mask < 8; ++$mask) {
	$bits = [($mask & 1) !== 0, ($mask & 2) !== 0, ($mask & 4) !== 0];
	$values = array_combine(['a', 'b', 'c'], array_map(static fn (bool $bit) : ByteTag => new ByteTag((int) $bit), $bits));
	foreach ($logic as $template => $expected) {
		foreach (['q', 'query'] as $prefix) {
			$check(strtr($template, [
				'A' => "$prefix.block_state('a')",
				'B' => "$prefix.block_state('b')",
				'C' => "$prefix.block_state('c')",
			]), $expected(...$bits), $values);
		}
	}
}

echo "OK   $count state condition checks\n";
