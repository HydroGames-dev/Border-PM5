<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Form\CustomForm;
use Britt\Form\CustomFormResponse;
use Britt\Form\SimpleForm;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;

final class CustomFormTest extends TestCase{

	private static function player() : Player{
		$player = (new \ReflectionClass(Player::class))->newInstanceWithoutConstructor();
		//mark it closed so its destructor doesn't try to disconnect it, and give it somewhere to log
		(new \ReflectionProperty(Entity::class, "closed"))->setValue($player, true);
		(new \ReflectionProperty(Player::class, "logger"))->setValue($player, new TestLogger());
		return $player;
	}

	/**
	 * @phpstan-param \Closure(CustomFormResponse) : void $onSubmit
	 */
	private static function form(\Closure $onSubmit) : CustomForm{
		return (new CustomForm("Test", fn(Player $player, CustomFormResponse $response) => $onSubmit($response)))
			->addLabel("Hello")
			->addInput("radius", "Radius")
			->addToggle("enabled", "Enabled")
			->addDropdown("color", "Colour", ["none", "red", "blue"]);
	}

	public function testResponseWithLabels() : void{
		$result = null;
		self::form(function(CustomFormResponse $response) use (&$result) : void{ $result = $response; })
			->handleResponse(self::player(), [null, " 50 ", true, 2]);
		self::assertInstanceOf(CustomFormResponse::class, $result);
		self::assertSame("50", $result->getString("radius"));
		self::assertTrue($result->getBool("enabled"));
		self::assertSame(2, $result->getInt("color"));
	}

	public function testResponseWithoutLabels() : void{
		$result = null;
		self::form(function(CustomFormResponse $response) use (&$result) : void{ $result = $response; })
			->handleResponse(self::player(), ["10", false, 0]);
		self::assertInstanceOf(CustomFormResponse::class, $result);
		self::assertSame("10", $result->getString("radius"));
	}

	public function testDropdownOutOfRange() : void{
		$this->expectException(FormValidationException::class);
		self::form(fn() => null)->handleResponse(self::player(), [null, "10", false, 3]);
	}

	public function testWrongType() : void{
		$this->expectException(FormValidationException::class);
		self::form(fn() => null)->handleResponse(self::player(), [null, 10, false, 0]);
	}

	public function testClosedFormCallsOnClose() : void{
		$closed = false;
		self::form(fn() => self::fail("not submitted"))
			->setOnClose(function() use (&$closed) : void{ $closed = true; })
			->handleResponse(self::player(), null);
		self::assertTrue($closed);
	}

	public function testSimpleFormButtons() : void{
		$clicked = null;
		$form = (new SimpleForm("Menu"))
			->addButton("A", null, function() use (&$clicked) : void{ $clicked = "A"; })
			->addButton("B", "textures/ui/World", function() use (&$clicked) : void{ $clicked = "B"; });
		$form->handleResponse(self::player(), 1);
		self::assertSame("B", $clicked);
		self::assertSame(["type" => "path", "data" => "textures/ui/World"], $form->jsonSerialize()["buttons"][1]["image"]);

		$this->expectException(FormValidationException::class);
		$form->handleResponse(self::player(), 2);
	}
}
