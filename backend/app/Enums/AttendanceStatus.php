<?php

namespace App\Enums;

/** Présence, MODELE_DE_DONNEES §3.11 (significative pour les inscriptions confirmées). */
enum AttendanceStatus: string
{
    case NotRecorded = 'NOT_RECORDED';
    case Present = 'PRESENT';
    case Absent = 'ABSENT';
}
