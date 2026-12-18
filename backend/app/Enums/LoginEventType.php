<?php

namespace App\Enums;

enum LoginEventType: string
{
    case Success = 'SUCCESS';
    case Failure = 'FAILURE';
}
