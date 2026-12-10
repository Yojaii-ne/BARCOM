<?php
/**
 * BARCOM — route table.
 *
 * Every screen in the three design files has a URL here, named after what the
 * button says: the "Settings" button links to /client/settings and lands on
 * ClientController::settings(). Read this file to see the whole system.
 *
 *   'url path' => ['Controller', 'action', 'HTTP verb']
 *
 * Verb defaults to GET. Use 'ANY' for a route that answers both.
 */

return [

    // ── PUBLIC ─────────────────────────────────────────────────────────────
    'landing'                 => ['PublicController', 'landing'],
    'manifest'                => ['PublicController', 'manifest'],   // web app manifest, full links
    'about'                   => ['PublicController', 'about'],
    'mission'                 => ['PublicController', 'mission'],
    'analytics'               => ['PublicController', 'analytics'],

    // ── AUTH ───────────────────────────────────────────────────────────────
    // The staff door. Same screen, no sign-up link.
    'staff'                   => ['AuthController', 'login'],
    'forgot'                 => ['AuthController', 'forgot'],
    'forgot/send'            => ['AuthController', 'sendResetCode', 'POST'],
    'reset'                  => ['AuthController', 'reset'],
    'reset/complete'         => ['AuthController', 'completeReset', 'POST'],
    // The forgot-password modal on the login page.
    'forgot/ajax/send'       => ['AuthController', 'ajaxSendReset',   'POST'],
    'forgot/ajax/verify'     => ['AuthController', 'ajaxVerifyReset', 'POST'],
    'forgot/ajax/password'   => ['AuthController', 'ajaxSetPassword', 'POST'],
    'login'                   => ['AuthController', 'showLogin'],
    'login/submit'            => ['AuthController', 'login',    'POST'],
    'register'                => ['AuthController', 'showRegister'],
    'register/submit'         => ['AuthController', 'register', 'POST'],
    'verify'                  => ['AuthController', 'showVerify'],
    'verify/submit'           => ['AuthController', 'verify',      'POST'],
    'verify/resend'           => ['AuthController', 'resendCode',  'POST'],
    // POST only. A GET logout can be fired by any third-party page that
    // embeds <img src=".../logout">, signing the person out unbidden.
    'language'                => ['PublicController', 'setLanguage', 'POST'],
    'logout'                  => ['AuthController', 'logout',   'POST'],

    // Every signed-in role: change the account email (JSON, two steps), and
    // the Help Center (FAQs, troubleshooting, how-to articles).
    'account/email/send'      => ['AccountController', 'emailSend',   'POST'],
    'account/email/verify'    => ['AccountController', 'emailVerify', 'POST'],
    'help'                    => ['AccountController', 'help'],
    // Phone notifications (Web Push).
    'account/push/subscribe'   => ['AccountController', 'pushSubscribe',   'POST'],
    'account/push/unsubscribe' => ['AccountController', 'pushUnsubscribe', 'POST'],
    'account/push/test'        => ['AccountController', 'pushTest',        'POST'],

    // ══ CLIENT ════════════════════════════════════════════════════════════
    'client'                  => ['ClientController', 'home'],
    'client/home'             => ['ClientController', 'home'],

    // File a complaint — the 5-step wizard
    'client/complaint/new'    => ['ClientController', 'newComplaint'],
    'client/complaint/preview'=> ['ClientController', 'previewCategory', 'POST'],  // live AJAX suggestion
    'client/complaint/store'  => ['ClientController', 'storeComplaint',  'POST'],

    // Track + detail
    'client/track'            => ['ClientController', 'track'],
    'client/complaint'        => ['ClientController', 'complaintDetail'],   // /client/complaint/{id}
    'client/complaint/reply'  => ['ClientController', 'replyToCase', 'POST'],
    'client/complaint/act'    => ['ClientController', 'actOnComplaint', 'POST'],
    'client/complaint/edit'   => ['ClientController', 'editComplaint'],   // /client/complaint/edit/{id}

    'client/appointments'     => ['ClientController', 'appointments'],
    'client/notifications'    => ['ClientController', 'notifications'],
    'client/notifications/read' => ['ClientController', 'markAllRead', 'POST'],
    'client/bulletin'         => ['ClientController', 'bulletin'],

    'client/appointment'     => ['ClientController', 'appointmentDetail'],   // /{id}
    'client/appointment/reschedule' => ['ClientController', 'requestReschedule', 'POST'],
    'client/settings/preferences'      => ['ClientController', 'savePreferences', 'POST'],
    'client/settings/contact/primary'  => ['ClientController', 'makeContactPrimary', 'POST'],
    'client/settings/contact/delete'   => ['ClientController', 'deleteContact', 'POST'],
    'client/analytics'         => ['ClientController', 'analytics'],
    'client/settings'         => ['ClientController', 'settings'],
    'client/settings/profile' => ['ClientController', 'saveProfile',  'POST'],
    'client/settings/contact' => ['ClientController', 'saveContact',  'POST'],
    'client/settings/id'      => ['ClientController', 'uploadId',     'POST'],
    'client/settings/password'=> ['ClientController', 'changePassword','POST'],
    'client/settings/prefs'   => ['ClientController', 'savePrefs',    'POST'],

    // ══ EMPLOYEE ══════════════════════════════════════════════════════════
    'employee'                => ['EmployeeController', 'home'],
    'employee/home'           => ['EmployeeController', 'home'],

    'employee/cases/phase'     => ['EmployeeController', 'entriesByPhase'],  // /{phase}
    'employee/cases'          => ['EmployeeController', 'cases'],           // Cases Board
    'employee/cases/status'   => ['EmployeeController', 'entriesByStatus'], // /employee/cases/status/{status}
    'employee/case'           => ['EmployeeController', 'caseDetail'],      // /employee/case/{id}

    // Process Options → the action dialog on a case
    'employee/case/process'   => ['EmployeeController', 'processOptions'],
    'employee/case/act'       => ['EmployeeController', 'act', 'POST'],
    'employee/case/privacy'   => ['EmployeeController', 'setPrivacy', 'POST'],
    'employee/case/collaborator/add'    => ['EmployeeController', 'addCollaborator', 'POST'],
    'employee/case/collaborator/remove' => ['EmployeeController', 'removeCollaborator', 'POST'],
    'employee/case/assign'    => ['EmployeeController', 'assignCase', 'POST'],
    'employee/case/process/submit' => ['EmployeeController', 'submitProcess', 'POST'],
    'employee/case/recategorize'   => ['EmployeeController', 'recategorize',  'POST'],

    // AI case assessment — staff verification and the complaint form.
    // Shared by Staff, Admin and Superadmin; the resident may open the form
    // for their own case once it is approved.
    'case/assessment/save'   => ['AssessmentController', 'save',   'POST'],
    'case/assessment/run'    => ['AssessmentController', 'run',    'POST'],
    'case/assessment/reopen' => ['AssessmentController', 'reopen', 'POST'],
    'case/form'              => ['AssessmentController', 'form'],       // /case/form/{id}
    'case/sheet'             => ['AssessmentController', 'sheet'],      // /case/sheet/{formId}
    'case/sheet/approve'     => ['AssessmentController', 'approveForm', 'POST'],
    'case/sheet/reopen'      => ['AssessmentController', 'reopenForm',  'POST'],

    // Statutory forms
    'employee/categorize'     => ['EmployeeController', 'categorizePreview', 'POST'],
    'employee/idl'            => ['EmployeeController', 'idlForm'],
    'employee/idl/submit'     => ['EmployeeController', 'storeIdl', 'POST'],
    // The Monitoring Form is filled from inside the Monitor dialog, so only
    // the read route remains. The standalone page it used to be filed from
    // had no link left pointing at it once the dialog took over, and leaving
    // the route reachable by typing the URL would let a form be filed without
    // the phase move that is supposed to accompany it.
    'employee/iir/view'       => ['EmployeeController', 'viewIir'],   // /employee/iir/view/{id}

    'employee/citizens'       => ['EmployeeController', 'citizens'],
    'employee/citizens/person'         => ['EmployeeController', 'personDetail'],   // /{id}
    'employee/citizens/person/save'    => ['EmployeeController', 'savePerson',   'POST'],
    'employee/citizens/person/archive' => ['EmployeeController', 'archivePerson','POST'],
    'employee/client'           => ['EmployeeController', 'clientDetail'],   // /{id}
    'employee/citizens/verify'=> ['EmployeeController', 'verifyId', 'POST'],

    'employee/categories'     => ['EmployeeController', 'categories'],
    'employee/category'       => ['EmployeeController', 'categoryDetail'],   // /{id}
    'employee/categories/suggest' => ['EmployeeController', 'suggestKeyword', 'POST'],

    'employee/forms'          => ['EmployeeController', 'forms'],
    'employee/employees'      => ['EmployeeController', 'employees'],
    'employee/employee'       => ['EmployeeController', 'employeeDetail'],   // /{id}

    'employee/alerts'         => ['EmployeeController', 'alerts'],
    'employee/alerts/read'    => ['EmployeeController', 'markAllRead', 'POST'],
    'employee/bulletin'       => ['EmployeeController', 'bulletin'],
    'employee/bulletin/post'  => ['EmployeeController', 'publishPost', 'POST'],
    'employee/suggestions'    => ['EmployeeController', 'suggestions'],
    'employee/suggestions/submit' => ['EmployeeController', 'submitSuggestion', 'POST'],

    'employee/forms/download'    => ['EmployeeController', 'downloadForm'],
    'employee/appointment'   => ['EmployeeController', 'appointmentDetail'],   // /{id}
    'employee/settings/preferences'    => ['EmployeeController', 'savePreferences', 'POST'],
    'employee/settings/contact'        => ['EmployeeController', 'saveContact', 'POST'],
    'employee/settings/contact/primary'  => ['EmployeeController', 'makeContactPrimary', 'POST'],
    'employee/settings/contact/delete'  => ['EmployeeController', 'deleteContact', 'POST'],
    'employee/analytics'       => ['EmployeeController', 'analytics'],
    'employee/settings'       => ['EmployeeController', 'settings'],
    'employee/settings/profile'  => ['EmployeeController', 'saveProfile',   'POST'],
    'employee/settings/password' => ['EmployeeController', 'changePassword','POST'],

    // ══ ADMIN  (Barangay Secretary) ═══════════════════════════════════════
    'admin'                   => ['AdminController', 'home'],
    'admin/home'              => ['AdminController', 'home'],

    'admin/cases/phase'        => ['AdminController', 'entriesByPhase'],  // /{phase}
    'admin/cases'             => ['AdminController', 'cases'],
    'admin/cases/status'      => ['AdminController', 'entriesByStatus'],   // /admin/cases/status/{status}
    'admin/case'              => ['AdminController', 'caseDetail'],        // /admin/case/{id}
    'admin/case/act'          => ['AdminController', 'act', 'POST'],
    'admin/case/privacy'      => ['AdminController', 'setPrivacy', 'POST'],
    'admin/case/collaborator/add'    => ['AdminController', 'addCollaborator', 'POST'],
    'admin/case/collaborator/remove' => ['AdminController', 'removeCollaborator', 'POST'],
    'admin/case/assign'       => ['AdminController', 'assignCase', 'POST'],

    'admin/citizens'          => ['AdminController', 'citizens'],
    'admin/citizens/person'         => ['AdminController', 'personDetail'],   // /{id}
    'admin/citizens/person/save'    => ['AdminController', 'savePerson',   'POST'],
    'admin/citizens/person/archive' => ['AdminController', 'archivePerson','POST'],
    'admin/citizens/verify'   => ['AdminController', 'verifyId', 'POST'],
    'admin/client'            => ['AdminController', 'clientDetail'],   // /{id}

    'admin/employees'         => ['AdminController', 'employees'],
    'admin/employee/desk/add'    => ['AdminController', 'addEmployeeDesk', 'POST'],
    'admin/employee/desk/remove' => ['AdminController', 'removeEmployeeDesk', 'POST'],
    'admin/employee'          => ['AdminController', 'employeeDetail'],
    'admin/employees/save'    => ['AdminController', 'saveEmployee', 'POST'],
    'admin/employees/desks'   => ['AdminController', 'saveDesks',    'POST'],

    'admin/categories'        => ['AdminController', 'categories'],
    'admin/category'          => ['AdminController', 'categoryDetail'],
    'admin/categories/confidentiality'         => ['AdminController', 'requestConfidentiality', 'POST'],
    'admin/categories/confidentiality/comment' => ['AdminController', 'commentConfidentiality', 'POST'],
    'admin/categories/color'     => ['AdminController', 'setCategoryColor', 'POST'],
    'admin/categories/suggest'=> ['AdminController', 'suggestKeyword', 'POST'],

    'admin/categorize'        => ['AdminController', 'categorizePreview', 'POST'],
    'admin/idl'               => ['AdminController', 'idlForm'],
    'admin/idl/submit'        => ['AdminController', 'storeIdl', 'POST'],
    'admin/iir/view'          => ['AdminController', 'viewIir'],
    'admin/categories/propose'=> ['AdminController', 'proposeCategory',   'POST'],
    'admin/categories/comment'=> ['AdminController', 'commentOnCategory', 'POST'],
    'admin/forms'             => ['AdminController', 'forms'],
    'admin/forms/propose'     => ['AdminController', 'proposeForm', 'POST'],
    'admin/audit'             => ['AdminController', 'auditLogs'],

    'admin/alerts'            => ['AdminController', 'alerts'],
    'admin/alerts/read'       => ['AdminController', 'markAllRead', 'POST'],
    'admin/bulletin'          => ['AdminController', 'bulletin'],
    'admin/bulletin/post'     => ['AdminController', 'publishPost', 'POST'],

    'admin/reports'            => ['AdminController', 'reports'],
    'admin/forms/download'       => ['AdminController', 'downloadForm'],
    'admin/forms/comment'        => ['AdminController', 'commentForm', 'POST'],
    'admin/appointment'      => ['AdminController', 'appointmentDetail'],   // /{id}
    'admin/categories/request'           => ['AdminController', 'requestCategoryChange', 'POST'],
    'admin/settings/preferences'       => ['AdminController', 'savePreferences', 'POST'],
    'admin/settings/contact'           => ['AdminController', 'saveContact', 'POST'],
    'admin/settings/contact/primary'   => ['AdminController', 'makeContactPrimary', 'POST'],
    'admin/settings/contact/delete'    => ['AdminController', 'deleteContact', 'POST'],
    'admin/analytics'          => ['AdminController', 'analytics'],
    'admin/settings'          => ['AdminController', 'settings'],
    'admin/settings/profile'  => ['AdminController', 'saveProfile',   'POST'],
    'admin/settings/password' => ['AdminController', 'changePassword','POST'],

    // ══ SUPERADMIN ════════════════════════════════════════════════════════
    'superadmin'              => ['SuperadminController', 'home'],
    'superadmin/home'         => ['SuperadminController', 'home'],
    // Makes the archive sweep demonstrable. The timer also runs it lazily,
    // but a thirty-day wait cannot be shown to anyone.
    'superadmin/archive-sweep' => ['SuperadminController', 'runArchiveSweep', 'POST'],

    'superadmin/barangays'    => ['SuperadminController', 'barangays'],
    'superadmin/barangays/save' => ['SuperadminController', 'saveBarangay', 'POST'],
    'superadmin/barangays/archive' => ['SuperadminController', 'archiveBarangay', 'POST'],

    'superadmin/categories/color'     => ['SuperadminController', 'setCategoryColor', 'POST'],
    'superadmin/categories'   => ['SuperadminController', 'categories'],
    'superadmin/categories/keyword' => ['SuperadminController', 'addKeyword',      'POST'],
    'superadmin/categories/approve' => ['SuperadminController', 'approveSuggestion','POST'],

    'superadmin/category-requests'        => ['SuperadminController', 'categoryRequests'],
    'superadmin/category-requests/decide' => ['SuperadminController', 'decideCategoryRequest', 'POST'],
    'superadmin/confidentiality/decide'    => ['SuperadminController', 'decideConfidentiality', 'POST'],
    'superadmin/forms'        => ['SuperadminController', 'forms'],
    'superadmin/forms/decide' => ['SuperadminController', 'decideForm', 'POST'],
    'superadmin/forms/publish'=> ['SuperadminController', 'publishForm', 'POST'],

    'superadmin/cases/status' => ['SuperadminController', 'entriesByStatus'],  // /{status}
    'superadmin/cases/phase'   => ['SuperadminController', 'entriesByPhase'],  // /{phase}
    'superadmin/cases'        => ['SuperadminController', 'cityCases'],
    'superadmin/case/collaborator/add'    => ['SuperadminController', 'addCollaborator', 'POST'],
    'superadmin/case/collaborator/remove' => ['SuperadminController', 'removeCollaborator', 'POST'],
    'superadmin/case'         => ['SuperadminController', 'caseDetail'],   // /superadmin/case/{id}
    'superadmin/case/close'   => ['SuperadminController', 'closeCase', 'POST'],

    'superadmin/citizens'     => ['SuperadminController', 'citizens'],
    'superadmin/citizens/person'         => ['SuperadminController', 'personDetail'],   // /{id}
    'superadmin/citizens/person/save'    => ['SuperadminController', 'savePerson',   'POST'],
    'superadmin/citizens/person/archive' => ['SuperadminController', 'archivePerson','POST'],
    'superadmin/client'         => ['SuperadminController', 'clientDetail'],   // /{id}
    'superadmin/citizens/verify' => ['SuperadminController', 'verifyId', 'POST'],

    'superadmin/audit'        => ['SuperadminController', 'auditLogs'],

    'superadmin/permissions'  => ['SuperadminController', 'permissions'],
    'superadmin/permissions/save'  => ['SuperadminController', 'savePermissions', 'POST'],
    'superadmin/permissions/reset' => ['SuperadminController', 'resetPermissions','POST'],

    'superadmin/configurations'      => ['SuperadminController', 'configurations'],
    'superadmin/configurations/save' => ['SuperadminController', 'saveConfig', 'POST'],
    'superadmin/configurations/backup' => ['SuperadminController', 'runBackup', 'POST'],

    'superadmin/alerts'       => ['SuperadminController', 'alerts'],
    'superadmin/alerts/read'  => ['SuperadminController', 'markAllRead', 'POST'],
    'superadmin/bulletin'     => ['SuperadminController', 'bulletin'],
    'superadmin/bulletin/archive' => ['SuperadminController', 'archivePost', 'POST'],
    'superadmin/bulletin/post'=> ['SuperadminController', 'publishPost', 'POST'],

    'superadmin/reports'       => ['SuperadminController', 'reports'],
    'superadmin/forms/download'  => ['SuperadminController', 'downloadForm'],
    'superadmin/appointment'  => ['SuperadminController', 'appointmentDetail'],   // /{id}
    'superadmin/staff/save'    => ['SuperadminController', 'saveStaff', 'POST'],
    'superadmin/staff/archive'  => ['SuperadminController', 'archiveStaff', 'POST'],
    'superadmin/employee/desk/add'    => ['SuperadminController', 'addEmployeeDesk', 'POST'],
    'superadmin/employee/desk/remove' => ['SuperadminController', 'removeEmployeeDesk', 'POST'],
    'superadmin/employee'      => ['SuperadminController', 'employeeDetail'],
    'superadmin/requests/archive'        => ['SuperadminController', 'archiveRequest', 'POST'],
    'superadmin/categories/confidential'  => ['SuperadminController', 'setConfidential', 'POST'],
    'superadmin/categories/decide'       => ['SuperadminController', 'decideCategoryChange', 'POST'],
    'superadmin/categories/archive'      => ['SuperadminController', 'archiveCategoryRequest', 'POST'],
    'superadmin/dictionary/category'     => ['SuperadminController', 'archiveDictionaryCategory', 'POST'],
    'superadmin/dictionary/keyword'      => ['SuperadminController', 'archiveDictionaryKeyword', 'POST'],
    'superadmin/forms/library-archive' => ['SuperadminController', 'archiveLibraryForm', 'POST'],
    'superadmin/settings/preferences'  => ['SuperadminController', 'savePreferences', 'POST'],
    'superadmin/settings/contact'      => ['SuperadminController', 'saveContact', 'POST'],
    'superadmin/settings/contact/primary'  => ['SuperadminController', 'makeContactPrimary', 'POST'],
    'superadmin/settings/contact/delete'  => ['SuperadminController', 'deleteContact', 'POST'],
    'superadmin/analytics/refresh' => ['SuperadminController', 'refreshAnalytics', 'POST'],
    'superadmin/analytics'     => ['SuperadminController', 'analytics'],
    'superadmin/configurations/test-email' => ['SuperadminController', 'testEmail', 'POST'],
    'superadmin/configurations/test-ai'    => ['SuperadminController', 'testAi', 'POST'],
    'superadmin/settings'     => ['SuperadminController', 'settings'],
    'superadmin/settings/profile'  => ['SuperadminController', 'saveProfile',   'POST'],
    'superadmin/settings/password' => ['SuperadminController', 'changePassword','POST'],
];
