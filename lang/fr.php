<?php
return [
    'app_name'        => 'ICEANOTES',
    'logout'          => 'Déconnexion',
    'admin_badge'     => 'admin',

    // Navigation
    'nav_home'        => 'Accueil',
    'nav_ecoles'      => 'Écoles',
    'nav_filieres'    => 'Filières',
    'nav_promotions'  => 'Promotions',
    'nav_modules'     => 'Modules',
    'nav_professeurs' => 'Professeurs',
    'nav_etudiants'   => 'Étudiants',
    'nav_notes'       => 'Notes',
    'nav_note_types'  => 'Types de notes',

    // Types utilisateurs
    'type_admin'       => 'Administrateur',
    'type_superviseur' => 'Superviseur',
    'type_user'        => 'Utilisateur',
    'type_guest'       => 'Invité',
    'protected_badge'  => 'Protégé',

    // Génériques
    'filter'          => 'Filtrer',
    'reset'           => 'Réinitialiser',
    'search'          => 'Rechercher…',
    'per_page'        => ':n / page',
    'actions'         => 'Actions',
    'edit'            => 'Modifier',
    'delete'          => 'Supprimer',
    'activate'        => 'Activer',
    'deactivate'      => 'Désactiver',
    'active'          => 'Actif',
    'inactive'        => 'Inactif',
    'save'            => 'Enregistrer',
    'cancel'          => 'Annuler',
    'add'             => 'Ajouter',
    'confirm_delete'  => 'Confirmer la suppression ? Cette action est irréversible.',
    'confirm_delete_2'=> 'Êtes-vous vraiment sûr ? Cliquez à nouveau pour confirmer.',

    // Login
    'login_title'          => 'Connexion',
    'login_heading'        => 'SE CONNECTER',
    'login_subheading'     => 'Veuillez saisir vos identifiants pour accéder à votre espace personnel.',
    'login_identifier'     => 'Identifiant',
    'login_password'       => 'Mot de passe',
    'login_remember'       => 'Se souvenir de moi',
    'login_submit'         => 'Se connecter',
    'login_show_password'  => 'Afficher le mot de passe',
    'login_hide_password'  => 'Masquer le mot de passe',

    // Marque
    'app_full_name'   => 'INSTITUT CATHOLIQUE EUROPÉEN DES AMÉRIQUES',
    'app_brand'       => 'ICEA NOTES',
    'app_tagline'     => 'Votre plateforme unifiée pour la notation, le suivi et les parcours des Étudiants.',
    'app_copyright'   => 'ICEANOTES. Tous droits réservés.',

    // Accueil
    'accueil_title'     => 'Toutes les notes',
    'accueil_title_prof'=> 'Mes notes',
    'notes_total'       => ':n note(s)',
    'add_note'          => '+ Ajouter une note',

    // Écoles (badges + CRUD)
    'ecole'                => 'École',
    'ecoles'               => 'Écoles',
    'ecoles_title'         => 'Écoles',
    'ecoles_count'         => ':n école(s)',
    'ecole_nom'            => 'Nom de l\'école',
    'ecole_description'    => 'Description (facultatif)',
    'ecole_color'          => 'Couleur',
    'ecole_add'            => 'Ajouter une école',
    'ecole_filieres_count' => 'Filières',
    'ecole_delete_blocked' => 'Impossible : des filières sont liées à cette école.',

    // Filières
    'filieres_title'    => 'Filières',
    'filieres_count'    => ':n filière(s)',
    'filiere_nom'       => 'Nom de la filière',
    'section'           => 'Section',
    'promotions_count'  => 'Promotions',

    // Promotions
    'promotions_title'    => 'Promotions',
    'promotions_count'    => ':n promotion(s)',
    'promotion_nom'       => 'Niveau (L1, L2, L3, Master…)',
    'promotion_promo'     => 'Nom de la promo (ex: Lilo et Stitch — facultatif)',
    'promotion_annee'     => 'Année (ex: 2026-2027)',
    'promotion_filiere'   => 'Filière',
    'promotion_ordre'     => 'Ordre',
    'promotion_label'     => 'Promotion',
    'promo_label'         => 'Promo',
    'annee'               => 'Année',
    'filiere'             => 'Filière',
    'diplome'             => 'Niveau',
    'promo'               => 'Promo',
    'modules_count'       => 'Modules',
    'etudiants_count'     => 'Étudiants',

    // Professeurs
    'professeurs_title' => 'Professeurs',
    'professeurs_count' => ':n professeur(s)',
    'prof_prenom'       => 'Prénom',
    'prof_nom'          => 'Nom',
    'prof_email'        => 'prenom.nom@icea-edu.fr',
    'prof_password'     => 'Mot de passe (défaut : icea)',
    'add_professeur'    => 'Ajouter un professeur',

    // Modules
    'modules_title'       => 'Modules',
    'modules_title_prof'  => 'Modules — mes modules',
    'modules_page_count'  => ':n module(s)',
    'module_nom'          => 'Nom du module',
    'niveau'              => 'Niveau',
    'professeur'          => 'Professeur',
    'add_module'          => 'Ajouter le module',

    // Étudiants
    'etudiants_title'      => 'Étudiants',
    'etudiants_page_count' => ':n étudiant(s)',
    'etudiant_prenom'      => 'Prénom',
    'etudiant_nom'         => 'Nom',
    'add_etudiant'         => 'Ajouter un étudiant',

    // Notes
    'notes_title'       => 'Notes',
    'notes_title_prof'  => 'Notes — mes modules',
    'notes_page_count'  => ':n note(s)',
    'etudiant'          => 'Étudiant',
    'module'            => 'Module',
    'type'              => 'Type',
    'note'              => 'Note',
    'date'              => 'Date',
    'add_note_btn'      => 'Ajouter la note',
    'note_slash'        => 'Note /20',
    'error_note_range'  => 'La note doit être entre 0 et 20.',
    'error_note_exists' => 'Cette note existe déjà.',
    'error_champs'      => 'Champs invalides.',
    'error_prof_module' => 'Vous ne pouvez noter que dans vos modules.',
    'error_filiere'     => "Le module et l'étudiant ne sont pas dans la même filière.",

    // Types de notes
    'note_types_title'       => 'Types de notes',
    'note_types_count'       => ':n type(s)',
    'note_type_nom'          => 'Nom (ex: CC1, Examen…)',
    'note_type_sur'          => 'Sur (barème)',
    'note_type_ordre'        => 'Ordre',
    'note_type_coef'         => 'Coef',
    'notes_count'            => 'Notes',
    'moyenne'                => 'Moyenne',
    'no_students_or_modules' => 'Aucun étudiant ou module correspondant.',
    'no_module_for_level'    => 'Aucun module pour ce niveau',

    // Statuts
    'ok_add'            => 'Ajout effectué.',
    'ok_edit'           => 'Modification effectuée.',
    'ok_delete'         => 'Suppression effectuée.',
    'ok_toggle'         => 'Statut mis à jour.',
    'error_generic'     => 'Une erreur est survenue.',
    'cannot_deactivate_admin'   => 'Impossible de désactiver un administrateur.',
    'cannot_delete_admin'       => 'Impossible de supprimer un administrateur.',
    'cannot_delete_superviseur' => 'Impossible de supprimer un superviseur.',
];