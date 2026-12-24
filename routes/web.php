<?php

use Dedoc\Scramble\Scramble;

/*
| The home page shows the API documentation (also available at /docs/api).
| Same access rule as the docs: open in the local environment only.
*/
Scramble::registerUiRoute('/')->name('home');
