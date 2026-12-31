<?php
declare(strict_types=1);

class Controller_Test
{
	public function test( ?string $a = NULL, ?string $b = NULL ): string
	{
		return 'Called: Controller_Test::test('.( $a ?? 'NULL' ).', '.( $b ?? 'NULL' ).')';
	}
}
