<?php
return [
    'app_name'        => 'ICEANOTES',
    'logout'          => 'Logout',
    'admin_badge'     => 'admin',

    // Navigation
    'nav_home'        => 'Home',
    'nav_ecoles'      => 'Schools',
    'nav_filieres'    => 'Programs',
    'nav_promotions'  => 'Promotions',
    'nav_modules'     => 'Modules',
    'nav_professeurs' => 'Teachers',
    'nav_etudiants'   => 'Students',
    'nav_notes'       => 'Grades',
    'nav_note_types'  => 'Grade types',

    // User types
    'type_admin'       => 'Administrator',
    'type_superviseur' => 'Supervisor',
    'type_user'        => 'User',
    'type_guest'       => 'Guest',
    'protected_badge'  => 'Protected',

    // Generic
    'filter'          => 'Filter',
    'reset'           => 'Reset',
    'search'          => 'Search…',
    'per_page'        => ':n / page',
    'actions'         => 'Actions',
    'edit'            => 'Edit',
    'delete'          => 'Delete',
    'activate'        => 'Enable',
    'deactivate'      => 'Disable',
    'active'          => 'Active',
    'inactive'        => 'Inactive',
    'save'            => 'Save',
    'cancel'          => 'Cancel',
    'add'             => 'Add',
    'confirm_delete'  => 'Confirm deletion? This cannot be undone.',
    'confirm_delete_2'=> 'Are you sure? Click again to confirm.',

    // Login
    'login_title'          => 'Sign in',
    'login_heading'        => 'SIGN IN',
    'login_subheading'     => 'Please enter your credentials to access your personal space.',
    'login_identifier'     => 'Username',
    'login_password'       => 'Password',
    'login_remember'       => 'Remember me',
    'login_submit'         => 'Sign in',
    'login_show_password'  => 'Show password',
    'login_hide_password'  => 'Hide password',

    // Brand
    'app_full_name'   => 'INSTITUT CATHOLIQUE EUROPÉEN DES AMÉRIQUES',
    'app_brand'       => 'ICEA NOTES',
    'app_tagline'     => 'Your unified platform for grading, tracking and student pathways.',
    'app_copyright'   => 'ICEANOTES. All rights reserved.',

    // Home
    'accueil_title'     => 'All grades',
    'accueil_title_prof'=> 'My grades',
    'notes_total'       => ':n grade(s)',
    'add_note'          => '+ Add a grade',

    // Schools (badges + CRUD)
    'ecole'                => 'School',
    'ecoles'               => 'Schools',
    'ecoles_title'         => 'Schools',
    'ecoles_count'         => ':n school(s)',
    'ecole_nom'            => 'School name',
    'ecole_description'    => 'Description (optional)',
    'ecole_color'          => 'Color',
    'ecole_add'            => 'Add a school',
    'ecole_filieres_count' => 'Programs',
    'ecole_delete_blocked' => 'Cannot delete: programs are linked to this school.',

    // Programs
    'filieres_title'    => 'Programs',
    'filieres_count'    => ':n program(s)',
    'filiere_nom'       => 'Program name',
    'section'           => 'Section',
    'promotions_count'  => 'Promotions',

    // Promotions
    'promotions_title'    => 'Promotions',
    'promotions_count'    => ':n promotion(s)',
    'promotion_nom'       => 'Level (L1, L2, L3, Master…)',
    'promotion_promo'     => 'Promo name (e.g. Lilo and Stitch — optional)',
    'promotion_annee'     => 'Year (e.g. 2026-2027)',
    'promotion_filiere'   => 'Program',
    'promotion_ordre'     => 'Order',
    'promotion_label'     => 'Promotion',
    'promo_label'         => 'Promo',
    'annee'               => 'Year',
    'filiere'             => 'Program',
    'diplome'             => 'Level',
    'promo'               => 'Promo',
    'modules_count'       => 'Modules',
    'etudiants_count'     => 'Students',

    // Teachers
    'professeurs_title' => 'Teachers',
    'professeurs_count' => ':n teacher(s)',
    'prof_prenom'       => 'First name',
    'prof_nom'          => 'Last name',
    'prof_email'        => 'first.last@icea-edu.fr',
    'prof_password'     => 'Password (default: icea)',
    'add_professeur'    => 'Add a teacher',

    // Modules
    'modules_title'       => 'Modules',
    'modules_title_prof'  => 'Modules — my modules',
    'modules_page_count'  => ':n module(s)',
    'module_nom'          => 'Module name',
    'niveau'              => 'Level',
    'professeur'          => 'Teacher',
    'add_module'          => 'Add module',

    // Students
    'etudiants_title'      => 'Students',
    'etudiants_page_count' => ':n student(s)',
    'etudiant_prenom'      => 'First name',
    'etudiant_nom'         => 'Last name',
    'add_etudiant'         => 'Add a student',

    // Grades
    'notes_title'       => 'Grades',
    'notes_title_prof'  => 'Grades — my modules',
    'notes_page_count'  => ':n grade(s)',
    'etudiant'          => 'Student',
    'module'            => 'Module',
    'type'              => 'Type',
    'note'              => 'Grade',
    'date'              => 'Date',
    'add_note_btn'      => 'Add grade',
    'note_slash'        => 'Grade /20',
    'error_note_range'  => 'Grade must be between 0 and 20.',
    'error_note_exists' => 'This grade already exists.',
    'error_champs'      => 'Invalid fields.',
    'error_prof_module' => 'You can only grade in your modules.',
    'error_filiere'     => 'The module and the student are not in the same program.',

    // Grade types
    'note_types_title'       => 'Grade types',
    'note_types_count'       => ':n type(s)',
    'note_type_nom'          => 'Name (e.g. CC1, Exam…)',
    'note_type_sur'          => 'Out of',
    'note_type_ordre'        => 'Order',
    'note_type_coef'         => 'Coef',
    'notes_count'            => 'Grades',
    'moyenne'                => 'Average',
    'no_students_or_modules' => 'No matching student or module.',
    'no_module_for_level'    => 'No module for this level',

    // Status
    'ok_add'            => 'Added.',
    'ok_edit'           => 'Updated.',
    'ok_delete'         => 'Deleted.',
    'ok_toggle'         => 'Status updated.',
    'error_generic'     => 'An error occurred.',
    'cannot_deactivate_admin'   => 'Cannot deactivate an administrator.',
    'cannot_delete_admin'       => 'Cannot delete an administrator.',
    'cannot_delete_superviseur' => 'Cannot delete a supervisor.',
];