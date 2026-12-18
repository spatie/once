<?php

namespace Spatie\Once\Test;

use Spatie\Once\Cache;

beforeEach(function () {
    $this->cache = Cache::getInstance();
    $this->cache->enable();
    $this->cache->flush();
});

it('will run the a callback without arguments only once', function () {
    $testClass = new class() {
        public function getNumber()
        {
            return once(function () {
                return rand(1, 10000000);
            });
        }
    };

    $firstResult = $testClass->getNumber();

    expect($firstResult)->toBeGreaterThanOrEqual(1);
    expect($firstResult)->toBeLessThanOrEqual(10000000);

    foreach (range(1, 100) as $i) {
        expect($testClass->getNumber())->toBe($firstResult);
    }
});

it('will run the given callback only once per variation arguments in use', function () {
    $testClass = new class() {
        public function getNumberForLetter($letter)
        {
            return once(function () use ($letter) {
                return $letter.rand(1, 10000000);
            });
        }
    };

    foreach (range('A', 'Z') as $letter) {
        $firstResult = $testClass->getNumberForLetter($letter);
        expect($firstResult)->toStartWith($letter);

        foreach (range(1, 100) as $i) {
            expect($testClass->getNumberForLetter($letter))->toBe($firstResult);
        }
    }
});

it('will run the given callback only once when an array argument contains a closure', function () {
    $testClass = new class() {
        public int $counter = 0;

        public function getNumber(array $callbacks): int
        {
            return once(fn () => ++$this->counter);
        }
    };

    $callbacks = [fn () => 'first', 'nested' => [fn () => 'second']];

    expect($testClass->getNumber($callbacks))->toBe(1);
    expect($testClass->getNumber($callbacks))->toBe(1);

    $otherCallbacks = $callbacks;
    $otherCallbacks['nested'][0] = fn () => 'second';

    expect($testClass->getNumber($otherCallbacks))->toBe(2);
    expect($testClass->getNumber($otherCallbacks))->toBe(2);
    expect($testClass->getNumber($callbacks))->toBe(1);
});

it('memoizes recursive array arguments', function (bool $withClosure) {
    $testClass = new class() {
        public int $counter = 0;

        public function getNumber(array $arguments): int
        {
            return once(fn () => ++$this->counter);
        }
    };

    $arguments = ['number' => 42];
    $arguments['self'] = &$arguments;

    if ($withClosure) {
        $arguments['callback'] = fn () => 42;
    }

    expect($testClass->getNumber($arguments))->toBe(1);
    expect($testClass->getNumber($arguments))->toBe(1);

    $arguments['number'] = 43;

    expect($testClass->getNumber($arguments))->toBe(2);
    expect($testClass->getNumber($arguments))->toBe(2);
    expect($arguments['self']['number'])->toBe(43);
})->with([false, true]);

it('preserves referenced callbacks in array arguments', function () {
    $testClass = new class() {
        public int $counter = 0;

        public function getNumber(array $arguments): int
        {
            return once(function () use ($arguments): int {
                $this->counter++;

                return $arguments['nested']['callback']();
            });
        }
    };

    $callback = fn () => 42;
    $originalCallback = $callback;
    $nested = ['callback' => &$callback];
    $arguments = ['nested' => &$nested];

    expect($testClass->getNumber($arguments))->toBe(42);
    expect($testClass->getNumber($arguments))->toBe(42);
    expect($testClass->counter)->toBe(1);
    expect($callback)->toBe($originalCallback);
    expect($arguments['nested']['callback'])->toBe($originalCallback);

    $callback = fn () => 43;

    expect($testClass->getNumber($arguments))->toBe(43);
    expect($testClass->getNumber($arguments))->toBe(43);
    expect($testClass->counter)->toBe(2);
});

it('distinguishes nested closures from literal argument values', function () {
    $testClass = new class() {
        public int $counter = 0;

        public function getNumber(array $arguments): int
        {
            return once(fn () => ++$this->counter);
        }
    };

    $callback = fn () => 42;
    $literal = 'closure#'.spl_object_id($callback);
    $marker = ['closure', spl_object_id($callback)];

    expect($testClass->getNumber([$callback]))->toBe(1);
    expect($testClass->getNumber([$literal]))->toBe(2);
    expect($testClass->getNumber([$marker]))->toBe(3);
    expect($testClass->getNumber([$callback]))->toBe(1);
    expect($testClass->getNumber([$literal]))->toBe(2);
    expect($testClass->getNumber([$marker]))->toBe(3);
});

it('will run the given callback only once for falsy result', function () {
    $testClass = new class() {
        public $counter = 0;

        public function getNull()
        {
            return once(function () {
                $this->counter++;
            });
        }
    };

    expect($testClass->getNull())->toBeNull();
    expect($testClass->getNull())->toBeNull();
    expect($testClass->getNull())->toBeNull();

    expect($testClass->counter)->toBe(1);
});

it('will memoize falsey return values and run the callback only once', function (mixed $value): void {
    $testClass = new class() {
        public int $counter = 0;

        public mixed $value;

        public function getValue(): mixed
        {
            return once(function (): mixed {
                $this->counter++;

                return $this->value;
            });
        }
    };

    $testClass->value = $value;

    expect($testClass->getValue())->toBe($value);
    expect($testClass->getValue())->toBe($value);
    expect($testClass->getValue())->toBe($value);

    expect($testClass->counter)->toBe(1);
})->with([
    'null' => [null],
    'false' => [false],
    'zero' => [0],
    'zero float' => [0.0],
    'empty string' => [''],
    'string zero' => ['0'],
    'empty array' => [[]],
]);

it('will work properly with unset objects', function () {
    $previousNumbers = [];

    foreach (range(1, 5) as $number) {
        $testClass = new TestClass();

        $number = $testClass->getRandomNumber();

        expect($previousNumbers)->not()->toContain($number);

        $previousNumbers[] = $number;

        unset($testClass);
    }
});

it('will remember the memoized value when serialized when called in the same request', function () {
    $testClass = new TestClass();

    $firstNumber = $testClass->getRandomNumber();

    expect($testClass->getRandomNumber())->toBe($firstNumber);

    $serialized = serialize($testClass);
    $unserialized = unserialize($serialized);
    unset($unserialized);

    expect($testClass->getRandomNumber())->toBe($firstNumber);
});

it('will run callback once on static method', function () {
    $object = new class() {
        public static function getNumber()
        {
            return once(function () {
                return rand(1, 10000000);
            });
        }
    };
    $class = get_class($object);

    $firstResult = $class::getNumber();

    expect($firstResult)->toBeGreaterThanOrEqual(1);
    expect($firstResult)->toBeLessThanOrEqual(10000000);

    foreach (range(1, 100) as $i) {
        expect($class::getNumber())->toBe($firstResult);
    }
});

it('will run callback once on static method per variation arguments in use', function () {
    $object = new class() {
        public static function getNumberForLetter($letter)
        {
            return once(function () use ($letter) {
                return $letter.rand(1, 10000000);
            });
        }
    };
    $class = get_class($object);

    foreach (range('A', 'Z') as $letter) {
        $firstResult = $class::getNumberForLetter($letter);
        expect($firstResult)->toStartWith($letter);

        foreach (range(1, 100) as $i) {
            expect($class::getNumberForLetter($letter))->toBe($firstResult);
        }
    }
});

it('can flush the entire cache', function () {
    $testClass = new class() {
        public function getNumber()
        {
            return once(function () {
                return random_int(1, 10000000);
            });
        }
    };

    $firstResult = $testClass->getNumber();

    Cache::getInstance()->flush();

    expect($testClass->getNumber())->not()->toBe($firstResult);
});

it('can enable and disable the cache', function () {
    $testClass = new class() {
        public function getNumber()
        {
            return once(function () {
                return random_int(1, 10000000);
            });
        }
    };

    expect($this->cache->isEnabled())->toBeTrue();
    expect($testClass->getNumber())->toBe($testClass->getNumber());

    $this->cache->disable();
    expect($this->cache->isEnabled())->toBeFalse();
    expect($testClass->getNumber())->not()->toBe($testClass->getNumber());

    $this->cache->enable();
    expect($this->cache->isEnabled())->toBeTrue();
    expect($testClass->getNumber())->toBe($testClass->getNumber());
});

it('will not throw error with eval', function () {
    $result = eval('return once( function () { return random_int(1, 1000); } ) ;');

    expect(in_array($result, range(1, 1000)))->toBeTrue();
});

it('will differentiate between closures', function () {
    $testClass = new class() {
        public function getNumber()
        {
            $closure = function () {
                return once(function () {
                    return random_int(1, 1000);
                });
            };

            return $closure();
        }

        public function secondNumber()
        {
            $closure = function () {
                return once(function () {
                    return random_int(1001, 2000);
                });
            };

            return $closure();
        }
    };

    expect($testClass->secondNumber())->not()->toBe($testClass->getNumber());
});

it('will run callback once for closure called on differemt lines', function () {
    $testClass = new class() {
        public function getNumbers()
        {
            $closure = function () {
                return once(function () {
                    return random_int(1, 10000000);
                });
            };

            $numbers[] = $closure();
            $numbers[] = $closure();

            return $numbers;
        }
    };

    $results = $testClass->getNumbers();
    expect($results[1])->toBe($results[0]);
});

it('will work in global functions', function () {
    function globalFunction()
    {
        return once(function () {
            return random_int(1, 10000000);
        });
    }

    expect(globalFunction())->toBe(globalFunction());
});

it('will work with two static functions with the same name', function () {
    $a = new class() {
        public static function getName()
        {
            return once(function () {
                return 'A';
            });
        }
    };

    $b = new class() {
        public static function getName()
        {
            return once(function () {
                return 'B';
            });
        }
    };

    $aClass = get_class($a);
    $bClass = get_class($b);

    expect($aClass::getName())->toBe('A');
    expect($bClass::getName())->toBe('B');
});

it('will run callback once per class when a static method is called on a subclass', function () {
    $subclass = get_class(new class() extends TestClass {});

    expect(TestClass::getCalledClassName())->toBe(TestClass::class);
    expect($subclass::getCalledClassName())->toBe($subclass);
    expect(TestClass::getCalledClassName())->toBe(TestClass::class);
});

it('can count the items in the cache', function() {
    expect($this->cache->count())->toBe(0);

    $testClass = (new TestClass());
    $testClass->getRandomNumber();
    expect($this->cache->count())->toBe(1);

    $anotherTestClass = (new TestClass());
    $anotherTestClass->getRandomNumber();
    expect($this->cache->count())->toBe(2);
});
