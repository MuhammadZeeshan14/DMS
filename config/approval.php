<?php

return [

    'legal_document_types' => [
        'Legal', 'Contract', 'Agreement', 'Policy', 'Compliance', 'Regulatory',
    ],

    /*
    | When true, confidential/legal docs require system admin after dept approval.
    | When false, department approval alone publishes even sensitive docs.
    */
    'require_system_for_sensitive' => env('APPROVAL_REQUIRE_SYSTEM', true),

    /*
    | Allow uploader (or admin) to resubmit a rejected document into the dept queue.
    */
    'allow_resubmit' => env('APPROVAL_ALLOW_RESUBMIT', true),

    'statuses' => [
        'pending_dept'   => 'Pending Department Approval',
        'pending_system' => 'Pending System Approval',
        'published'      => 'Published',
        'rejected'       => 'Rejected',
    ],

    'event_labels' => [
        'submitted'        => 'Submitted for approval',
        'dept_approved'    => 'Department approved',
        'system_approved'  => 'System approved',
        'published'        => 'Published',
        'rejected'         => 'Rejected',
        'resubmitted'      => 'Resubmitted',
    ],

    /*
    | Visual step order for the workflow dashboard (not a designer — fixed product path).
    */
    'steps' => [
        'submitted',
        'pending_dept',
        'pending_system',
        'published',
    ],

];
