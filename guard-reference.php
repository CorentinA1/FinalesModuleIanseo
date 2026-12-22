<?php
/**
 * guard-reference.php — références du garde-fou (guard.php).
 *
 * - versions        : versions d'IANSEO validées (garde-fou vert).
 * - TargetNoPadding : longueur des numéros de cible écrits (FinSchedule.FSTarget).
 * - functions       : nom => paramètres attendus (début de liste) et empreintes SHA-1 du code par version.
 *                     Sans empreinte : signature seule.
 * - columns         : colonnes lues ou écrites par le module, avec leur DATA_TYPE.
 * - constants       : constantes d'IANSEO utilisées.
 *
 * Nouvelle version d'IANSEO : lancer `php dev/empreintes.php`, relire le code des fonctions dont l'empreinte
 * change, puis ajouter la version ici.
 */
return [
    'versions' => ['2026-10-26'],
    'TargetNoPadding' => 4,

    'functions' => [
        // Écriture des cibles de l'écran natif N° de cible : le module écrit les mêmes lignes (lib.php, Finale_layout()).
        'SetTargetDb' => ['params' => ['Key', 'Value', 'Type', 'Letter'], 'sha1' => ['2026-10-26' => 'f9db1cb14a04e5925421fbb71753133a63ee1967']],
        'SetTargetDbAssign' => ['params' => ['Event', 'Team', 'Matchno', 'Value', 'Letter'], 'sha1' => ['2026-10-26' => '4815bc0d7bca6361b410c79d272227938731bd46']],
        // Règle des cibles en conflit (rouge dans N° de cible) : reprise par Finale_conflicts().
        'getRedTargets' => ['params' => ['Event', 'Team'], 'sha1' => ['2026-10-26' => '63780c315abf39718cf30c15e99a81660d9a280b']],
        // Phases et places du tableau.
        'namePhase' => ['params' => ['startPhase', 'curPhase'], 'sha1' => ['2026-10-26' => 'e7834477be5a7031552fce39e02bed8fd56d6918']],
        'useGrPostion2' => ['params' => ['startPhase', 'curPhase'], 'sha1' => ['2026-10-26' => '4de5729f622c4755178ab526bcbeb21309b5a630']],
        'isFirstPhase' => ['params' => ['startPhase', 'curPhase'], 'sha1' => ['2026-10-26' => 'c696da0bb351385265c1efe48e6269695243bfe6']],
        // Nombre d'inscrits par épreuve (prévision des byes) : signature seule.
        'getStatEntriesByEvent' => ['params' => ['ORIS']],
        // Épreuves liées (Finale_link_events()) : phases standard et 1re phase réelle d'un tableau.
        'getStandardPhases' => ['params' => []],
        'valueFirstPhase' => ['params' => ['startPhase']],

        'getModuleParameter' => ['params' => ['module', 'param', 'defaultValue', 'TourId', 'clear']],
        'setModuleParameter' => ['params' => ['module', 'param', 'value', 'TourId']],
        'CheckTourSession' => ['params' => ['PrintCrack', 'popup']],
        'checkFullACL' => ['params' => ['feature', 'subFeature', 'level', 'redirect', 'TourId']],
        'hasFullACL' => ['params' => ['feature', 'subFeature', 'level', 'TourId']],
        'IsBlocked' => ['params' => ['Bit']],
        'JsonOut' => ['params' => ['JSON']],
        'safe_r_SQL' => ['params' => ['SQL', 'use', 'force']],
        'safe_w_SQL' => ['params' => ['SQL', 'use', 'acc_error']],
        'safe_w_BeginTransaction' => ['params' => []],
        'safe_w_Commit' => ['params' => []],
        'safe_w_Rollback' => ['params' => []],
    ],

    'constants' => [
        'ProgramVersion', 'TargetNoPadding', 'BIT_BLOCK_TOURDATA',
        'AclCompetition', 'AclRoot', 'AclReadOnly', 'AclReadWrite',
    ],

    'columns' => [
        'FinSchedule' => ['FSEvent' => 'varchar', 'FSTeamEvent' => 'tinyint', 'FSMatchNo' => 'tinyint', 'FSTournament' => 'int', 'FSTarget' => 'varchar',
                          'FSGroup' => 'int', 'FSScheduledDate' => 'date', 'FSScheduledTime' => 'time', 'FSScheduledLen' => 'smallint', 'FSLetter' => 'varchar'],
        'FinWarmup' => ['FwTournament' => 'int', 'FwEvent' => 'varchar', 'FwTeamEvent' => 'int', 'FwDay' => 'date', 'FwTime' => 'time', 'FwDuration' => 'int',
                        'FwMatchTime' => 'time', 'FwTargets' => 'text', 'FwOptions' => 'text'],
        'Events' => ['EvCode' => 'varchar', 'EvTeamEvent' => 'tinyint', 'EvTournament' => 'int', 'EvEventName' => 'varchar', 'EvProgr' => 'int',
                     'EvFinalFirstPhase' => 'tinyint', 'EvNumQualified' => 'int', 'EvFinalAthTarget' => 'tinyint', 'EvMatchMultipleMatches' => 'tinyint',
                     'EvElimType' => 'tinyint', 'EvCodeParent' => 'varchar', 'EvCodeParentWinnerBranch' => 'tinyint', 'EvDistance' => 'varchar', 'EvTargetSize' => 'int', 'EvFinalTargetType' => 'tinyint'],
        'Grids' => ['GrMatchNo' => 'tinyint', 'GrPosition' => 'smallint', 'GrPosition2' => 'smallint', 'GrPhase' => 'tinyint'],
        'Phases' => ['PhId' => 'tinyint', 'PhLevel' => 'tinyint', 'PhIndTeam' => 'tinyint'],
        'Finals' => ['FinEvent' => 'varchar', 'FinMatchNo' => 'tinyint', 'FinTournament' => 'int', 'FinAthlete' => 'int'],
        'TeamFinals' => ['TfEvent' => 'varchar', 'TfMatchNo' => 'tinyint', 'TfTournament' => 'int', 'TfTeam' => 'int'],
        'Session' => ['SesTournament' => 'int', 'SesType' => 'varchar', 'SesTar4Session' => 'int', 'SesFirstTarget' => 'int'],
        'Tournament' => ['ToId' => 'int', 'ToWhenFrom' => 'date', 'ToWhenTo' => 'date', 'ToCategory' => 'tinyint', 'ToLocRule' => 'varchar', 'ToTypeSubRule' => 'varchar'],
        'ModulesParameters' => ['MpModule' => 'varchar', 'MpParameter' => 'varchar', 'MpTournament' => 'int', 'MpValue' => 'mediumtext'],
    ],
];
