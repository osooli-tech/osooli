<?php

declare(strict_types=1);

/**
 * Vocabulary shared by every edit form. Mirrors lang/ar/common.php.
 */
return [
    // Controls
    'choose' => '— Choose —',
    'save' => 'Save',
    'close' => 'Close',
    'cancel' => 'Cancel',
    'create' => 'Add',
    'edit' => 'Edit',
    'archive' => 'Archive',
    'restore' => 'Restore',
    'delete' => 'Delete',
    'search' => 'Search',
    'optional' => 'Optional',

    // Outcomes
    'created' => 'Added',
    'updated' => 'Changes saved',
    'archived' => 'Archived',
    'restored' => 'Restored',
    'deleted' => 'Deleted',

    // Guards
    'confirm_archive' => 'Archive this record? It can be restored later.',
    'confirm_delete' => 'This deletes permanently and cannot be undone. Continue?',
    'no_results' => 'No results',
    'report_preparing' => 'Preparing the report…',
    'report_wait' => 'This can take a few seconds',
    'report_language' => 'Which language should the report be in?',
    'report_arabic' => 'العربية',
    'report_english' => 'English',
    'search_choose' => 'Type to search, then choose…',
    'clear' => 'Clear',

    // Date picker
    'pick_date' => 'Pick a date…',
    'today' => 'Today',
    'previous_month' => 'Previous month',
    'next_month' => 'Next month',
    'gregorian_equivalent' => 'Gregorian:',
    'hijri_equivalent' => 'Hijri:',

    // Date added — filter and sortable column on every list
    'created_at' => 'Date added',
    'created_from' => 'Date added — from',
    'created_to' => 'Date added — to',
    'sort_by_date' => 'Sort by date added',

    'unauthorized' => 'You do not have permission for this action',

    'conflict' => 'Someone else changed this record after you opened it. Your edit was not saved, so their work is not lost. Reopen the record to see its current state, then re-apply your change.',

    // Under every phone field.
    'phone_hint' => 'In Saudi Arabia: 05xxxxxxxx. Elsewhere: start with the country code, such as +962.',
];
