<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use Britt\Border\ScheduleStep;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase{

	private static function border() : Border{
		$border = new Border("world", 0, 0, 100);
		$border->setSchedule([
			new ScheduleStep(20, 50, 40), //wait 1s, then shrink to 50 over 2s
			new ScheduleStep(0, 25, 0), //then at once to 25
		]);
		return $border;
	}

	public function testStepsRunOneAfterAnother() : void{
		$border = self::border();
		self::assertNull($border->getTicksUntilNextStep(), "not running yet");
		$border->startSchedule();
		self::assertTrue($border->isActive());
		self::assertSame(20, $border->getTicksUntilNextStep());
		self::assertSame(50, $border->getNextScheduleStep()?->radius);

		$border->tick(19);
		self::assertSame(1, $border->getTicksUntilNextStep());
		$border->tick();
		self::assertTrue($border->isResizing(), "step 1 started");
		self::assertSame(1, $border->getScheduleStepsStarted());
		self::assertNull($border->getTicksUntilNextStep(), "the next wait starts after the shrink");

		$border->tick(40);
		self::assertSame(50, $border->getRadius());
		self::assertFalse($border->isResizing());
		self::assertSame(0, $border->getTicksUntilNextStep());

		$border->tick();
		self::assertSame(25, $border->getRadius(), "step 2 is immediate");
		self::assertFalse($border->isScheduleRunning());
		self::assertTrue($border->isScheduleFinished());
		self::assertFalse($border->isActive());
	}

	public function testStoppingKeepsTheSize() : void{
		$border = self::border();
		$border->startSchedule();
		$border->tick(20);
		$border->tick(20); //halfway through step 1
		$border->update(function(Border $border) : void{
			$border->stopSchedule();
			$border->cancelResize();
		});
		self::assertFalse($border->isActive());
		self::assertFalse($border->isScheduleFinished());
		self::assertSame(75, $border->getRadius());
	}

	public function testEmptyScheduleCantStart() : void{
		$this->expectException(\LogicException::class);
		(new Border("world", 0, 0, 10))->startSchedule();
	}

	public function testRemovingAStepKeepsThePosition() : void{
		$border = self::border();
		$border->addScheduleStep(new ScheduleStep(20, 10, 20));
		$border->startSchedule();
		$border->tick(20);
		$border->tick(40); //step 1 done
		self::assertSame(1, $border->getScheduleStepsStarted());
		self::assertTrue($border->removeScheduleStep(0));
		self::assertSame(0, $border->getScheduleStepsStarted());
		self::assertSame(25, $border->getNextScheduleStep()?->radius, "still the step that came after step 1");
		self::assertFalse($border->removeScheduleStep(5));
	}

	public function testScheduleIsSavedWithItsProgress() : void{
		$border = self::border();
		$border->startSchedule();
		$border->tick(5);
		$data = $border->toArray();
		self::assertSame([["wait" => "1s", "radius" => 50, "time" => "2s"], ["wait" => "0s", "radius" => 25, "time" => "0s"]], $data["schedule"]);

		$copy = Border::fromArray("world", $data);
		self::assertTrue($copy->isScheduleRunning());
		self::assertSame(15, $copy->getTicksUntilNextStep());
		self::assertSame($data, $copy->toArray());
	}

	public function testScheduleTimesCanBeWrittenByHand() : void{
		$border = Border::fromArray("world", ["radius" => 500, "schedule" => [
			["wait" => "10m", "radius" => 250, "time" => "5m"],
			["wait" => 30, "radius" => 100, "time" => "1h30m"],
		]]);
		$steps = $border->getSchedule();
		self::assertSame(10 * 60 * 20, $steps[0]->waitTicks);
		self::assertSame(5 * 60 * 20, $steps[0]->durationTicks);
		self::assertSame(30 * 20, $steps[1]->waitTicks);
		self::assertSame(90 * 60 * 20, $steps[1]->durationTicks);
		self::assertFalse($border->isScheduleRunning());
	}

	public function testInvalidStepsAreRejected() : void{
		$this->expectException(\InvalidArgumentException::class);
		Border::fromArray("world", ["radius" => 500, "schedule" => [["wait" => "soon", "radius" => 5, "time" => 1]]]);
	}
}
