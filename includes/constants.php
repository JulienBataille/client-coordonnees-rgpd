<?php
defined('ABSPATH') || exit;

class CCRGPD_Constants
{
    public const MENU_SLUG = 'coordonnees-client';
    public const OPTION_GROUP = 'coordonnees_client_group';
    public const OPTION_GROUP_RGPD = 'coordonnees_rgpd_group';

    /** Version du schéma des réglages migrés par CCRGPD_Plugin::maybe_upgrade (jusqu'à 5). La 6 : CCRGPD_Migration. */
    public const DB_VERSION = 5;

    /**
     * IP publiques de l'infrastructure Matrys-Tech (Nginx Proxy Manager), cible de l'enregistrement A
     * des domaines du parc. Mode d'hébergement « matrys » publié seulement si le domaine y pointe
     * (CCRGPD_Hosting). Modifiable sans nouvelle version par le filtre ccrgpd_matrys_ips.
     */
    public const MATRYS_IPS = ['217.182.252.137'];

    public const COUNTRIES = [
        'FR' => ['name' => 'France', 'code' => '+33'],
        'BE' => ['name' => 'Belgique', 'code' => '+32'],
        'CH' => ['name' => 'Suisse', 'code' => '+41'],
        'LU' => ['name' => 'Luxembourg', 'code' => '+352'],
        'DE' => ['name' => 'Allemagne', 'code' => '+49'],
        'ES' => ['name' => 'Espagne', 'code' => '+34'],
        'IT' => ['name' => 'Italie', 'code' => '+39'],
        'GB' => ['name' => 'Royaume-Uni', 'code' => '+44'],
    ];

    /** Pays dont le 0 initial est conservé dans le format international (+39 06...) */
    public const KEEP_TRUNK_ZERO = ['IT'];

    /** Profil de structure : pilote les champs affichés, les mentions et les contrôles */
    public const PROFILES = [
        '' => '-- Choisir --',
        'societe' => 'Société commerciale (SARL, SAS, SA, SNC...)',
        'artisan' => 'Artisan (immatriculé au RNE, secteur des métiers)',
        'liberal' => 'Profession libérale ou réglementée',
        'association' => 'Association',
        'collectivite' => 'Collectivité ou établissement public',
    ];

    /** Libellé du directeur de la publication dans les mentions légales (vide : Directeur) */
    public const RESPONSABLE_TITRES = [
        '' => 'Directeur de la publication',
        'directrice' => 'Directrice de la publication',
    ];

    public const FORMES_JURIDIQUES = [
        '' => '-- Sélectionner --',
        'EI' => 'Entrepreneur individuel (EI)',
        'EIRL' => 'EIRL',
        'EURL' => 'EURL',
        'SARL' => 'SARL',
        'SAS' => 'SAS',
        'SASU' => 'SASU',
        'SA' => 'SA',
        'SCI' => 'SCI',
        'SNC' => 'SNC',
        'SCOP' => 'SCOP',
        'Association' => 'Association loi 1901',
        'Autre' => 'Autre',
    ];

    /** Formes qui publient un capital social */
    public const FORMES_CAPITAL = ['EURL', 'SARL', 'SAS', 'SASU', 'SA', 'SCI', 'SNC', 'SCOP'];

    public const NATURE_JURIDIQUE = [
        '1000'=>'EI','1100'=>'EI','1200'=>'EI','1300'=>'EI',
        '5485'=>'EURL','5499'=>'SARL','5498'=>'SARL',
        '5710'=>'SAS','5720'=>'SAS','5785'=>'SASU',
        '5505'=>'SA','5510'=>'SA','5599'=>'SA',
        '6540'=>'SCI','6541'=>'SCI','6542'=>'SCI',
        '5308'=>'SNC','5203'=>'SCOP','5309'=>'SCOP',
        '9210'=>'Association','9220'=>'Association','9221'=>'Association',
        // Collectivités territoriales et EPCI
        '7210'=>'Commune','7220'=>'Département','7230'=>'Région',
        '7343'=>'Communauté urbaine','7344'=>'Communauté d\'agglomération',
        '7345'=>'Métropole','7346'=>'Communauté de communes',
    ];

    /**
     * Greffe du tribunal de commerce par département (code postal).
     * Un tableau = plusieurs greffes dans le département : le greffe n'est pas déduit, il est choisi à l'import.
     */
    public const GREFFES = [
        '01'=>'Bourg-en-Bresse','02'=>'Saint-Quentin','03'=>'Cusset','04'=>'Manosque','05'=>'Gap',
        '06'=>['Nice','Cannes','Grasse','Antibes'],'07'=>'Aubenas','08'=>'Sedan','09'=>'Foix','10'=>'Troyes','11'=>'Narbonne',
        '12'=>'Rodez','13'=>['Marseille','Aix-en-Provence','Salon-de-Provence','Tarascon'],'14'=>'Caen','15'=>'Aurillac','16'=>'Angoulême',
        '17'=>['La Rochelle','Saintes'],'18'=>'Bourges','19'=>'Brive-la-Gaillarde','2A'=>'Ajaccio','2B'=>'Bastia',
        '21'=>'Dijon','22'=>'Saint-Brieuc','23'=>'Guéret','24'=>['Périgueux','Bergerac'],'25'=>'Besançon',
        '26'=>'Valence','27'=>'Évreux','28'=>'Chartres','29'=>'Quimper','30'=>'Nîmes',
        '31'=>'Toulouse','32'=>'Auch','33'=>['Bordeaux','Libourne'],'34'=>'Montpellier','35'=>'Rennes',
        '36'=>'Châteauroux','37'=>'Tours','38'=>'Grenoble','39'=>'Lons-le-Saunier','40'=>['Dax','Mont-de-Marsan'],
        '41'=>'Blois','42'=>'Saint-Étienne','43'=>'Le Puy-en-Velay','44'=>'Nantes','45'=>'Orléans',
        '46'=>'Cahors','47'=>'Agen','48'=>'Mende','49'=>'Angers','50'=>'Coutances',
        '51'=>'Châlons-en-Champagne','52'=>'Chaumont','53'=>'Laval','54'=>'Nancy','55'=>'Bar-le-Duc',
        '56'=>'Vannes','57'=>'Metz','58'=>'Nevers','59'=>'Lille','60'=>'Beauvais',
        '61'=>'Alençon','62'=>'Arras','63'=>'Clermont-Ferrand','64'=>['Pau','Bayonne'],'65'=>'Tarbes',
        '66'=>'Perpignan','67'=>'Strasbourg','68'=>'Mulhouse','69'=>'Lyon','70'=>'Vesoul',
        '71'=>'Mâcon','72'=>'Le Mans','73'=>'Chambéry','74'=>'Annecy','75'=>'Paris',
        '76'=>'Rouen','77'=>'Meaux','78'=>'Versailles','79'=>'Niort','80'=>'Amiens',
        '81'=>'Albi','82'=>'Montauban','83'=>['Toulon','Fréjus','Draguignan'],'84'=>'Avignon','85'=>'La Roche-sur-Yon',
        '86'=>'Poitiers','87'=>'Limoges','88'=>'Épinal','89'=>'Auxerre','90'=>'Belfort',
        '91'=>'Évry','92'=>'Nanterre','93'=>'Bobigny','94'=>'Créteil','95'=>'Pontoise',
        '971'=>'Pointe-à-Pitre','972'=>'Fort-de-France','973'=>'Cayenne','974'=>'Saint-Denis','976'=>'Mamoudzou',
    ];

    /**
     * Coordonnées de l'agence. Source de vérité : ces constantes. La base ne stocke qu'une surcharge
     * (valeur différente), de sorte qu'un changement ici se propage à tout le parc par la mise à jour.
     */
    public const DEFAULT_OPTIONS = [
        'matrys_name' => 'Agence de communication MATRYS',
        'matrys_url' => 'https://matrys.fr',
        'matrys_address' => "28 rue Victor Hugo\n40400 Tartas",
        'matrys_tel' => '05 58 73 41 57',
        'matrys_country' => 'FR',
    ];

    /**
     * Hébergeurs proposés dans l'onglet Agence & hébergeur.
     * « matrys » : sites sur l'infrastructure Matrys-Tech. Identité légale centralisée ici :
     * une correction (raison sociale, adresse) se propage à tout le parc par la mise à jour.
     */
    public const HOSTS = [
        'matrys' => [
            'label' => 'Infrastructure MATRYS (vérifiée par le DNS)',
            'name' => 'Agence de communication MATRYS',
            'address' => "28 rue Victor Hugo\n40400 Tartas\nFrance",
            'tel' => '05 58 73 41 57',
            'url' => 'https://matrys.fr',
            'country' => 'FR',
        ],
        'ovh' => [
            'label' => 'OVH',
            'name' => 'OVH SAS',
            'address' => "2 rue Kellermann\n59100 Roubaix\nFrance",
            'tel' => '1007',
            'url' => 'https://www.ovhcloud.com',
            'country' => 'FR',
        ],
        'custom' => [
            'label' => 'Autre hébergeur (saisie libre)',
        ],
    ];

    public const FIELD_TYPES = [
        // Forminator
        'name' => 'Nom, prénom',
        'email' => 'Adresse email',
        'phone' => 'Numéro de téléphone',
        'address' => 'Adresse postale',
        'textarea' => 'Message / Commentaire',
        'text' => 'Texte libre',
        'number' => 'Données numériques',
        'date' => 'Date',
        'upload' => 'Fichiers téléchargés',
        'select' => 'Choix (liste déroulante)',
        'radio' => 'Choix (boutons radio)',
        'checkbox' => 'Choix multiples (cases à cocher)',
        'consent' => 'Consentement',
        'stripe' => 'Données de paiement',
        'paypal' => 'Données de paiement',
        'signature' => 'Signature électronique',
        // SureForms
        'input' => 'Texte libre',
        'multi-choice' => 'Choix multiples',
        'dropdown' => 'Liste déroulante',
        'gdpr' => 'Consentement RGPD',
        'url' => 'URL / Lien',
        'file-upload' => 'Fichiers téléchargés',
        'rating' => 'Évaluation',
        'range-slider' => 'Curseur de valeur',
    ];

    /** Types de champ qui recueillent un consentement explicite */
    public const CONSENT_FIELD_TYPES = ['consent', 'gdpr', 'gdprcheckbox'];

    public const RETENTION = [
        '6_months' => '6 mois',
        '1_year' => '1 an',
        '2_years' => '2 ans',
        '3_years' => '3 ans',
        '5_years' => '5 ans',
        'until_unsubscribe' => 'Jusqu\'à désinscription',
        'contract_plus_3' => 'Durée du contrat + 3 ans',
        'until_account_deletion' => 'Jusqu\'à la suppression du compte',
        'custom' => 'Durée personnalisée',
    ];

    public const RETENTION_UNITS = [
        'days' => 'jours',
        'weeks' => 'semaines',
        'months' => 'mois',
        'years' => 'ans',
    ];

    public const LEGAL_BASIS = [
        'consent' => 'Consentement',
        'precontractual' => 'Mesures précontractuelles prises à votre demande',
        'contract' => 'Exécution d\'un contrat',
        'legal_obligation' => 'Obligation légale',
        'legitimate_interest' => 'Intérêt légitime',
        'public_interest' => 'Mission d\'intérêt public',
    ];

    public const ACCESSIBILITY_STATUS = [
        '' => '-- Non renseigné --',
        'non' => 'Non conforme',
        'partiel' => 'Partiellement conforme',
        'total' => 'Totalement conforme',
    ];

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** Jours au format schema.org (openingHoursSpecification) */
    public const DAYS_SCHEMA = [
        'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday',
        'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday',
    ];

    // TEXTES COMPLETS POUR LES PAGES LÉGALES
    public const TRANSLATIONS = [
        'fr_FR' => [
            // Autorité de protection des données
            'dpa_name' => 'CNIL',
            'dpa_url' => 'https://www.cnil.fr',

            // Mentions légales - Titre
            'ml_title' => 'Mentions légales',

            // Mentions légales - Éditeur
            'ml_editor' => 'Éditeur du site',
            'ml_editor_intro' => 'Le site %s est édité par :',
            'ml_responsible' => 'Directeur de la publication :',
            'ml_responsible_directrice' => 'Directrice de la publication :',
            'ml_capital' => 'au capital de %s',
            'ml_siret' => 'SIRET',
            'ml_rcs' => 'RCS',
            'ml_tva' => 'N° TVA intracommunautaire',
            'ml_rna' => 'N° RNA',
            'ml_rne' => 'Immatriculation : Registre national des entreprises (secteur des métiers et de l\'artisanat), SIREN %s',

            // Mentions légales - Profession réglementée
            'ml_profession' => 'Profession réglementée',
            'ml_profession_title' => 'Titre professionnel : %1$s, obtenu en %2$s.',
            'ml_profession_ordre' => 'Organisme professionnel d\'inscription : %s.',
            'ml_profession_regles' => 'Règles professionnelles applicables : %s.',

            // Mentions légales - Hébergement
            'ml_hosting' => 'Réalisation et hébergement',
            'ml_realisation' => 'Réalisation',
            'ml_host' => 'Hébergement',
            'ml_host_intro' => 'Le site est hébergé par :',
            'ml_host_missing' => 'Hébergeur à renseigner.',

            // Mentions légales - Médiation
            'ml_mediation' => 'Médiation de la consommation',
            'ml_mediation_text' => 'Conformément aux articles L.612-1 et suivants du Code de la consommation, en cas de litige que nous n\'aurions pas pu régler à la suite d\'une réclamation écrite adressée à nos services, vous pouvez recourir gratuitement au médiateur de la consommation dont nous relevons :',
            'ml_mediation_text_delai' => 'Conformément aux articles L.612-1 et suivants du Code de la consommation, si notre réponse à votre réclamation écrite ne vous satisfait pas, ou en l\'absence de réponse dans un délai de 60 jours, vous pouvez recourir gratuitement au médiateur de la consommation dont nous relevons :',
            'ml_mediation_un_an' => 'Le médiateur doit être saisi dans un délai d\'un an à compter de votre réclamation écrite auprès de nos services (article L.612-2 du Code de la consommation).',
            'ml_mediation_sante' => 'Sont exclus les litiges nés d\'une prestation qui a fait l\'objet d\'une prescription médicale par un médecin.',

            // Mentions légales - Propriété intellectuelle
            'ml_intellectual' => 'Propriété intellectuelle',
            'ml_intellectual_text' => 'Le contenu de ce site internet est protégé par les droits de propriété intellectuelle et notamment par le droit d\'auteur. Toute reproduction de ces contenus est conditionnée à un accord explicite préalable, en vertu de l\'article L.122-4 du Code de la Propriété Intellectuelle.',
            'ml_intellectual_contact' => 'Pour toute demande d\'autorisation ou d\'information, veuillez nous contacter par email : %s.',
            'ml_credits' => 'Crédits :',

            // Mentions légales - Informations
            'ml_info' => 'Informations et exclusions',
            'ml_info_text1' => 'L\'éditeur de ce site met en œuvre tous les moyens dont il dispose pour assurer une information fiable et une mise à jour des contenus. Toutefois, des erreurs ou omissions peuvent survenir.',
            'ml_info_text2' => 'L\'éditeur du site n\'est en aucun cas responsable de l\'utilisation faite de ces informations, et de tout préjudice direct ou indirect pouvant en découler. Les photos présentes sur ce site sont non contractuelles.',
            'ml_info_text3' => 'Les liens hypertextes mis en place dans le cadre du présent site internet en direction d\'autres ressources présentes sur le réseau Internet ne sauraient engager la responsabilité de l\'éditeur.',

            // Mentions légales - Données personnelles
            'ml_personal_data' => 'Données personnelles',
            'ml_personal_data_text' => 'L\'éditeur de ce site s\'engage à ce que les traitements de données personnelles soient conformes au Règlement Général sur la Protection des Données (RGPD) et à la loi Informatique et Libertés.',
            'ml_privacy_link' => 'Pour en savoir plus sur le traitement de vos données personnelles, consultez notre %s.',
            'ml_privacy_page' => 'politique de confidentialité',

            'updated' => 'Dernière mise à jour : %s',

            // Politique de confidentialité - Titre
            'pc_title' => 'Politique de confidentialité',

            // Politique de confidentialité - Introduction
            'pc_intro' => '%s s\'engage à ce que les traitements de données personnelles effectués sur %s soient conformes au Règlement Général sur la Protection des Données (RGPD) et à la loi Informatique et Libertés.',

            // Politique de confidentialité - Données collectées
            'pc_data_collected' => 'Données collectées',
            'pc_data_text1' => 'Nous nous engageons à ne collecter que le minimum de données nécessaires au bon fonctionnement du service fourni par ce site internet. Le caractère obligatoire ou facultatif des données collectées vous est signalé au moment de leur saisie.',
            'pc_data_text2' => 'Certaines données sont collectées automatiquement du fait de vos actions sur le site afin d\'effectuer des mesures d\'audience ou sont nécessaires à la prévention et la résolution d\'incidents techniques.',
            'pc_data_text2_none' => 'Certaines données techniques (adresse IP, type de navigateur, pages consultées) sont enregistrées automatiquement par le serveur d\'hébergement, pour la sécurité du site et la résolution d\'incidents techniques.',
            'pc_data_text3' => 'Les données sont conservées pendant toute la durée d\'utilisation du service puis sont archivées pour une durée supplémentaire en lien avec les durées de prescription et de conservation légale.',

            // Politique de confidentialité - Traitements
            'pc_treatments' => 'Traitements de données personnelles',
            'pc_table_data' => 'Données collectées',
            'pc_form_data_generic' => 'Les informations que vous saisissez dans ce formulaire.',
            'pc_table_purpose' => 'Finalité',
            'pc_table_legal' => 'Base légale',
            'pc_table_retention' => 'Durée de conservation',
            'pc_recipients' => 'Destinataires des données :',
            'pc_third_party' => 'Sous-traitants :',
            'pc_retention_ip' => '%1$s (adresse IP anonymisée après %2$s)',

            // Destinataires, sous-traitants, transferts
            'pc_processors_title' => 'Destinataires et sous-traitants',
            'pc_processors_intro' => 'Vos données sont destinées aux seules personnes habilitées de %s. Elles peuvent être confiées aux sous-traitants suivants, qui les traitent sur nos instructions :',
            'pc_transfers_title' => 'Transferts hors de l\'Union européenne',
            'pc_transfers_text' => 'Certains de ces prestataires sont établis hors de l\'Union européenne. Les transferts de données correspondants sont encadrés par les garanties suivantes :',
            'country_eu' => 'Union européenne',

            // Protection contre les robots (Cloudflare Turnstile)
            'pc_antibot_title' => 'Protection contre les robots',
            'pc_turnstile_text' => 'Nos formulaires sont protégés par Cloudflare Turnstile, service de Cloudflare, Inc. (États-Unis). À l\'affichage et à l\'envoi d\'un formulaire, Cloudflare reçoit votre adresse IP et des informations techniques sur votre navigateur (User-Agent, empreinte de connexion) afin de distinguer un visiteur humain d\'un robot. Ce traitement, strictement nécessaire à la sécurité du site, repose sur notre intérêt légitime et ne nécessite pas votre consentement. Cloudflare peut également utiliser ces données pour améliorer son service de détection, en tant que responsable de traitement. Les transferts vers les États-Unis sont encadrés par le Data Privacy Framework UE-États-Unis, auquel Cloudflare est certifiée.',
            'pc_turnstile_more' => 'Pour en savoir plus : %s.',
            'pc_turnstile_link' => 'politique de confidentialité de Turnstile',

            // Droits
            'rights_title' => 'Exercer vos droits',
            'rights_intro' => 'Pour toute information ou exercice de vos droits Informatique et Libertés sur les traitements de données personnelles gérés par %s, vous pouvez nous contacter :',
            'rights_email' => 'par email à %s',
            'rights_mail' => 'par courrier à',
            'rights_dpo' => 'Notre délégué à la protection des données (DPO) : %s',
            'rights_list' => 'Conformément au Règlement Général sur la Protection des Données (RGPD), vous disposez des droits suivants sur vos données : droit d\'accès, droit de rectification, droit d\'effacement (droit à l\'oubli), droit de limitation du traitement, droit à la portabilité des données, droit d\'opposition.',
            'rights_dpa' => 'Vous pouvez également introduire une réclamation auprès de la %s : %s',

            // Cookies
            'cookies_title' => 'Cookies',
            'cookies_info_title' => 'Informations sur les cookies',
            'cookies_info_text' => 'Pour des besoins de statistiques et d\'affichage, le présent site utilise des cookies. Il s\'agit de petits fichiers textes stockés sur votre disque dur afin d\'enregistrer des données techniques sur votre navigation.',
            'cookies_purpose_title' => 'Finalité des cookies utilisés',
            'cookies_choices_title' => 'Vos choix concernant les cookies',
            'cookies_choices_text' => 'Vous pouvez configurer votre logiciel de navigation de manière à ce que des cookies soient enregistrés ou rejetés, soit systématiquement, soit selon leur émetteur. Vous pouvez également configurer votre navigateur de manière à ce que l\'acceptation ou le refus des cookies vous soit proposé ponctuellement, avant qu\'un cookie soit susceptible d\'être enregistré.',
            'cookies_manage_text' => 'Vous pouvez modifier ou retirer votre consentement à tout moment :',
            'cookies_manage_button' => 'Gérer mes préférences cookies',
            'cookies_browser_text' => 'Pour plus d\'informations sur la gestion des cookies selon votre navigateur :',
            'cookies_none_text' => 'Le présent site n\'utilise aucun cookie ni autre traceur de mesure d\'audience, de publicité ou de réseau social : aucune information n\'est déposée ni lue sur votre terminal pendant votre navigation. Seul l\'espace d\'administration, réservé à l\'éditeur du site, utilise des cookies techniques indispensables à la connexion.',
            'cookies_none_text_antibot' => 'Le présent site n\'utilise aucun cookie ni autre traceur de mesure d\'audience, de publicité ou de réseau social. Sur les pages qui comportent un formulaire, le service de protection contre les robots (Cloudflare Turnstile) analyse les caractéristiques techniques de votre navigateur pour distinguer un visiteur humain d\'un robot : ce traitement est décrit dans la section « Protection contre les robots ». L\'espace d\'administration, réservé à l\'éditeur du site, utilise des cookies techniques indispensables à la connexion.',
            'cookies_exempt_only' => 'Le présent site n\'utilise aucun cookie ni autre traceur soumis à votre consentement : ni publicité, ni réseau social. La seule mesure d\'audience utilisée est exemptée de consentement et décrite ci-dessous.',
            'cookies_antibot_sentence' => 'Sur les pages qui comportent un formulaire, le service de protection contre les robots (Cloudflare Turnstile) analyse les caractéristiques techniques de votre navigateur : ce traitement est décrit dans la section « Protection contre les robots ».',
            'cookies_admin_sentence' => 'L\'espace d\'administration, réservé à l\'éditeur du site, utilise des cookies techniques indispensables à la connexion.',
            'cookies_services_title' => 'Services tiers utilisés',
            'cookies_services_intro' => 'Les services suivants peuvent déposer des cookies ou lire des informations sur votre terminal :',
            'cookies_consent_basic' => 'Les services de Google ne sont chargés qu\'après votre consentement : en cas de refus, aucune donnée ne leur est transmise.',
            'cookies_consent_basic_services' => 'Les services de Google (%s) ne sont chargés qu\'après votre consentement : en cas de refus, aucune donnée ne leur est transmise.',
            'cookies_consent_advanced' => 'Lorsque vous refusez les cookies de mesure d\'audience ou de publicité, les balises Google envoient tout de même des signaux sans cookie (mode de consentement avancé) : ils contiennent des informations techniques (adresse IP, type de navigateur, page consultée, horodatage), sans identifiant persistant, et permettent à Google d\'estimer la fréquentation du site.',

            // Matomo
            'matomo_title' => 'Mesure d\'audience',
            'matomo_exempt_text' => 'Ce site utilise Matomo pour établir des statistiques de fréquentation. Cet outil est configuré pour être exempté de consentement, dans les conditions fixées par la CNIL : il sert uniquement à mesurer l\'audience du site, les données ne sont ni recoupées avec d\'autres traitements ni transmises à des tiers, les traceurs ont une durée de vie limitée à 13 mois et les données collectées sont conservées 25 mois au plus.',
            'matomo_optout_text' => 'Vous pouvez vous opposer à cette mesure d\'audience :',
            'matomo_optout_mail' => 'Vous pouvez vous opposer à cette mesure d\'audience en nous écrivant à %s.',

            // Mention sous formulaire
            'notice_text' => '%1$s traite les données recueillies par ce formulaire pour %2$s (base légale : %3$s). Elles sont conservées %4$s et destinées à %5$s.',
            'notice_rights' => 'Vous pouvez accéder à vos données, les rectifier, les effacer ou vous opposer à leur traitement en écrivant à %s.',
            'notice_withdraw' => 'Vous pouvez retirer votre consentement à tout moment.',
            'notice_more' => 'En savoir plus : %s.',
            'notice_default_recipients' => 'nos services',
            'notice_during' => 'pendant %s',
            'notice_rt_until_unsubscribe' => 'jusqu\'à votre désinscription',
            'notice_rt_contract_plus_3' => 'pendant la durée du contrat, puis 3 ans',
            'notice_rt_until_account_deletion' => 'jusqu\'à la suppression de votre compte',

            // Accessibilité
            'a11y_title' => 'Déclaration d\'accessibilité',
            'a11y_mention' => 'Accessibilité : %s',
            'a11y_intro' => '%1$s s\'engage à rendre son site internet accessible%2$s. Cette déclaration d\'accessibilité s\'applique au site %3$s.',
            'a11y_law' => ', conformément à l\'article 47 de la loi n° 2005-102 du 11 février 2005',
            'a11y_state_title' => 'État de conformité',
            'a11y_state' => 'Le site %1$s est %2$s avec le %3$s.',
            'a11y_state_reason' => 'Les non-conformités et les contenus non accessibles sont énumérés ci-dessous.',
            'a11y_no_audit' => 'Aucun audit de conformité n\'a encore été réalisé.',
            'a11y_results_title' => 'Résultats des tests',
            'a11y_results' => 'L\'audit de conformité réalisé le %1$s%2$s révèle que %3$s %% des critères du %4$s sont respectés.',
            'a11y_by' => ' par %s',
            'a11y_issues_title' => 'Contenus non accessibles',
            'a11y_derogations_title' => 'Dérogations pour charge disproportionnée',
            'a11y_established_title' => 'Établissement de cette déclaration',
            'a11y_established' => 'Cette déclaration a été établie le %s.',
            'a11y_contact_title' => 'Retour d\'information et contact',
            'a11y_contact' => 'Si vous n\'arrivez pas à accéder à un contenu ou à un service, vous pouvez nous contacter pour être orienté vers une alternative accessible ou obtenir le contenu sous une autre forme :',
            'a11y_recourse_title' => 'Voies de recours',
            'a11y_recourse' => 'Si vous nous avez signalé un défaut d\'accessibilité qui vous empêche d\'accéder à un contenu ou à un service du site et que vous n\'avez pas obtenu de réponse satisfaisante, vous pouvez saisir le Défenseur des droits :',
            'a11y_recourse_form' => 'par le formulaire en ligne du Défenseur des droits',
            'a11y_recourse_delegate' => 'auprès d\'un délégué du Défenseur des droits dans votre région',
            'a11y_recourse_mail' => 'par courrier gratuit, sans affranchissement : Défenseur des droits, Libre réponse 71120, 75342 Paris CEDEX 07',
            'a11y_scheme' => 'Schéma pluriannuel de mise en accessibilité : %s.',
            'a11y_status_non' => 'non conforme',
            'a11y_status_partiel' => 'partiellement conforme',
            'a11y_status_total' => 'totalement conforme',

            // Coordonnées
            'review_google' => 'Laisser un avis Google',
            'directions' => 'Itinéraire',
            'gbp' => 'Notre fiche Google',
            'new_tab' => '(nouvel onglet)',
            'hours_closed' => 'fermé',
            'hours_slot' => '%1$s à %2$s',
            'hours_and' => ' et ',
            'hours_range' => 'Du %1$s au %2$s',
            'hours_pair' => '%1$s et %2$s',
            'day_mon' => 'lundi', 'day_tue' => 'mardi', 'day_wed' => 'mercredi', 'day_thu' => 'jeudi',
            'day_fri' => 'vendredi', 'day_sat' => 'samedi', 'day_sun' => 'dimanche',

            // Bases légales et durées (affichage public)
            'lb_consent' => 'Consentement',
            'lb_precontractual' => 'Mesures précontractuelles prises à votre demande',
            'lb_contract' => 'Exécution d\'un contrat',
            'lb_legal_obligation' => 'Obligation légale',
            'lb_legitimate_interest' => 'Intérêt légitime',
            'lb_public_interest' => 'Mission d\'intérêt public',
            'rt_6_months' => '6 mois',
            'rt_1_year' => '1 an',
            'rt_2_years' => '2 ans',
            'rt_3_years' => '3 ans',
            'rt_5_years' => '5 ans',
            'rt_until_unsubscribe' => 'Jusqu\'à désinscription',
            'rt_contract_plus_3' => 'Durée du contrat + 3 ans',
            'rt_until_account_deletion' => 'Jusqu\'à la suppression du compte',

            // Labels
            'email' => 'Email',
            'tel' => 'Tél',
        ],

        'en_US' => [
            'dpa_name' => 'ICO',
            'dpa_url' => 'https://ico.org.uk',
            'ml_title' => 'Legal Notice',
            'ml_editor' => 'Website Publisher',
            'ml_editor_intro' => 'The website %s is published by:',
            'ml_responsible' => 'Publication director:',
            'ml_responsible_directrice' => 'Publication director:',
            'ml_capital' => 'with a share capital of %s',
            'ml_siret' => 'SIRET',
            'ml_rcs' => 'Trade and Companies Register (RCS)',
            'ml_tva' => 'EU VAT number',
            'ml_rna' => 'RNA number',
            'ml_rne' => 'Registration: French National Business Register (crafts sector), SIREN %s',
            'ml_profession' => 'Regulated profession',
            'ml_profession_title' => 'Professional title: %1$s, awarded in %2$s.',
            'ml_profession_ordre' => 'Professional body: %s.',
            'ml_profession_regles' => 'Applicable professional rules: %s.',
            'ml_hosting' => 'Design and Hosting',
            'ml_realisation' => 'Design',
            'ml_host' => 'Hosting',
            'ml_host_intro' => 'The website is hosted by:',
            'ml_host_missing' => 'Hosting provider to be specified.',
            'ml_mediation' => 'Consumer mediation',
            'ml_mediation_text' => 'In accordance with Articles L.612-1 et seq. of the French Consumer Code, if a dispute could not be settled following a written complaint to our services, you may refer it free of charge to the consumer mediator we are registered with:',
            'ml_mediation_text_delai' => 'In accordance with Articles L.612-1 et seq. of the French Consumer Code, if our reply to your written complaint does not satisfy you, or if you receive no reply within 60 days, you may refer the dispute free of charge to the consumer mediator we are registered with:',
            'ml_mediation_un_an' => 'The mediator must be contacted within one year of your written complaint to us (Article L.612-2 of the French Consumer Code).',
            'ml_mediation_sante' => 'Disputes arising from a service prescribed by a doctor are excluded.',
            'ml_intellectual' => 'Intellectual Property',
            'ml_intellectual_text' => 'The content of this website is protected by intellectual property rights, including copyright. Any reproduction of this content requires explicit prior agreement, in accordance with the Intellectual Property Code.',
            'ml_intellectual_contact' => 'For any request for authorization or information, please contact us by email: %s.',
            'ml_credits' => 'Credits:',
            'ml_info' => 'Information and Disclaimers',
            'ml_info_text1' => 'The publisher of this site uses all available means to ensure reliable information and content updates. However, errors or omissions may occur.',
            'ml_info_text2' => 'The publisher is not responsible for the use made of this information, or any direct or indirect damage that may result. Photos on this site are not contractual.',
            'ml_info_text3' => 'Links to other resources on the Internet do not engage the publisher\'s responsibility.',
            'ml_personal_data' => 'Personal Data',
            'ml_personal_data_text' => 'The publisher is committed to ensuring that personal data processing complies with the GDPR and applicable data protection laws.',
            'ml_privacy_link' => 'For more information about how your data is processed, see our %s.',
            'ml_privacy_page' => 'privacy policy',
            'updated' => 'Last updated: %s',
            'pc_title' => 'Privacy Policy',
            'pc_intro' => '%s is committed to ensuring that personal data processing on %s complies with the GDPR and applicable data protection laws.',
            'pc_data_collected' => 'Data Collected',
            'pc_data_text1' => 'We are committed to collecting only the minimum data necessary for the proper functioning of the service provided by this website. Whether data is mandatory or optional is indicated at the time of entry.',
            'pc_data_text2' => 'Some data is automatically collected as a result of your actions on the site for audience measurement purposes or is necessary for the prevention and resolution of technical incidents.',
            'pc_data_text2_none' => 'Some technical data (IP address, browser type, pages visited) is automatically recorded by the hosting server for site security and technical troubleshooting.',
            'pc_data_text3' => 'Data is retained for the duration of service use and then archived for an additional period in accordance with legal prescription and retention requirements.',
            'pc_treatments' => 'Personal Data Processing',
            'pc_table_data' => 'Data collected',
            'pc_form_data_generic' => 'The information you enter in this form.',
            'pc_table_purpose' => 'Purpose',
            'pc_table_legal' => 'Legal basis',
            'pc_table_retention' => 'Retention period',
            'pc_recipients' => 'Data recipients:',
            'pc_third_party' => 'Subcontractors:',
            'pc_retention_ip' => '%1$s (IP address anonymised after %2$s)',
            'pc_processors_title' => 'Recipients and processors',
            'pc_processors_intro' => 'Your data is only accessible to authorised staff of %s. It may be entrusted to the following processors, acting on our instructions:',
            'pc_transfers_title' => 'Transfers outside the European Union',
            'pc_transfers_text' => 'Some of these providers are established outside the European Union. The corresponding data transfers are covered by the following safeguards:',
            'country_eu' => 'European Union',
            'pc_antibot_title' => 'Protection against bots',
            'pc_turnstile_text' => 'Our forms are protected by Cloudflare Turnstile, a service of Cloudflare, Inc. (United States). When a form is displayed or submitted, Cloudflare receives your IP address and technical information about your browser (User-Agent, connection fingerprint) in order to tell a human visitor from a bot. This processing is strictly necessary for the security of the site, relies on our legitimate interest and does not require your consent. Cloudflare may also use this data to improve its detection service, as a data controller. Transfers to the United States are covered by the EU-U.S. Data Privacy Framework, under which Cloudflare is certified.',
            'pc_turnstile_more' => 'Learn more: %s.',
            'pc_turnstile_link' => 'Turnstile privacy policy',
            'rights_title' => 'Exercise Your Rights',
            'rights_intro' => 'For any information or to exercise your data protection rights regarding personal data managed by %s, you can contact us:',
            'rights_email' => 'by email at %s',
            'rights_mail' => 'by mail at',
            'rights_dpo' => 'Our data protection officer (DPO): %s',
            'rights_list' => 'Under the GDPR, you have the following rights: right of access, right to rectification, right to erasure (right to be forgotten), right to restriction of processing, right to data portability, right to object.',
            'rights_dpa' => 'You may also lodge a complaint with the %s: %s',
            'cookies_title' => 'Cookies',
            'cookies_info_title' => 'Cookie Information',
            'cookies_info_text' => 'For statistics and display purposes, this site uses cookies. These are small text files stored on your hard drive to record technical data about your browsing.',
            'cookies_purpose_title' => 'Purpose of Cookies Used',
            'cookies_choices_title' => 'Your Cookie Choices',
            'cookies_choices_text' => 'You can configure your browser to accept or reject cookies, either systematically or depending on their source. You can also configure your browser to prompt you before a cookie is stored.',
            'cookies_manage_text' => 'You can change or withdraw your consent at any time:',
            'cookies_manage_button' => 'Manage my cookie preferences',
            'cookies_browser_text' => 'For more information about cookie management in your browser:',
            'cookies_none_text' => 'This site does not use any cookies or other trackers for audience measurement, advertising or social media: no information is stored on or read from your device while you browse. Only the administration area, reserved for the site publisher, uses technical cookies that are strictly necessary for logging in.',
            'cookies_none_text_antibot' => 'This site does not use any cookies or other trackers for audience measurement, advertising or social media. On pages with a form, the bot protection service (Cloudflare Turnstile) analyses technical characteristics of your browser to tell a human visitor from a bot: this processing is described in the "Protection against bots" section. The administration area, reserved for the site publisher, uses technical cookies that are strictly necessary for logging in.',
            'cookies_exempt_only' => 'This site does not use any cookies or other trackers that require your consent: no advertising, no social media. The only audience measurement used is exempt from consent and described below.',
            'cookies_antibot_sentence' => 'On pages with a form, the bot protection service (Cloudflare Turnstile) analyses technical characteristics of your browser: this processing is described in the "Protection against bots" section.',
            'cookies_admin_sentence' => 'The administration area, reserved for the site publisher, uses technical cookies that are strictly necessary for logging in.',
            'cookies_services_title' => 'Third-party services',
            'cookies_services_intro' => 'The following services may store cookies on or read information from your device:',
            'cookies_consent_basic' => 'Google services are only loaded after your consent: if you refuse, no data is sent to them.',
            'cookies_consent_basic_services' => 'Google services (%s) are only loaded after your consent: if you refuse, no data is sent to them.',
            'cookies_consent_advanced' => 'When you refuse audience measurement or advertising cookies, Google tags still send cookieless signals (advanced consent mode): they contain technical information (IP address, browser type, page viewed, timestamp), without any persistent identifier, and allow Google to estimate the site\'s traffic.',
            'matomo_title' => 'Audience measurement',
            'matomo_exempt_text' => 'This site uses Matomo to produce traffic statistics. This tool is configured to be exempt from consent under the conditions set by the CNIL: it is used solely to measure the site\'s audience, the data is neither combined with other processing nor shared with third parties, trackers have a lifetime of 13 months at most and the data collected is kept for 25 months at most.',
            'matomo_optout_text' => 'You can object to this audience measurement:',
            'matomo_optout_mail' => 'You can object to this audience measurement by writing to %s.',
            'notice_text' => '%1$s processes the data collected by this form in order to %2$s (legal basis: %3$s). It is kept %4$s and intended for %5$s.',
            'notice_rights' => 'You can access, rectify or erase your data, or object to its processing, by writing to %s.',
            'notice_withdraw' => 'You can withdraw your consent at any time.',
            'notice_more' => 'Learn more: %s.',
            'notice_default_recipients' => 'our staff',
            'notice_during' => 'for %s',
            'notice_rt_until_unsubscribe' => 'until you unsubscribe',
            'notice_rt_contract_plus_3' => 'for the duration of the contract, then 3 years',
            'notice_rt_until_account_deletion' => 'until your account is deleted',
            'a11y_title' => 'Accessibility statement',
            'a11y_mention' => 'Accessibility: %s',
            'a11y_intro' => '%1$s is committed to making its website accessible%2$s. This accessibility statement applies to %3$s.',
            'a11y_law' => ', in accordance with Article 47 of French Law No. 2005-102 of 11 February 2005',
            'a11y_state_title' => 'Compliance status',
            'a11y_state' => 'The website %1$s is %2$s with the %3$s.',
            'a11y_state_reason' => 'Non-compliances and inaccessible content are listed below.',
            'a11y_no_audit' => 'No compliance audit has been carried out yet.',
            'a11y_results_title' => 'Test results',
            'a11y_results' => 'The compliance audit carried out on %1$s%2$s shows that %3$s%% of the %4$s criteria are met.',
            'a11y_by' => ' by %s',
            'a11y_issues_title' => 'Inaccessible content',
            'a11y_derogations_title' => 'Exemptions for disproportionate burden',
            'a11y_established_title' => 'Preparation of this statement',
            'a11y_established' => 'This statement was prepared on %s.',
            'a11y_contact_title' => 'Feedback and contact',
            'a11y_contact' => 'If you cannot access some content or a service, you can contact us to be directed to an accessible alternative or to obtain the content in another form:',
            'a11y_recourse_title' => 'Enforcement procedure',
            'a11y_recourse' => 'If you reported an accessibility issue preventing you from accessing content or a service and did not receive a satisfactory answer, you can refer the matter to the French Defender of Rights (Défenseur des droits):',
            'a11y_recourse_form' => 'through the Defender of Rights online form',
            'a11y_recourse_delegate' => 'through a Defender of Rights delegate in your region',
            'a11y_recourse_mail' => 'by free post, no stamp needed: Défenseur des droits, Libre réponse 71120, 75342 Paris CEDEX 07',
            'a11y_scheme' => 'Multi-year accessibility plan: %s.',
            'a11y_status_non' => 'not compliant',
            'a11y_status_partiel' => 'partially compliant',
            'a11y_status_total' => 'fully compliant',
            'review_google' => 'Leave a Google review',
            'directions' => 'Directions',
            'gbp' => 'Our Google profile',
            'new_tab' => '(new tab)',
            'hours_closed' => 'closed',
            'hours_slot' => '%1$s to %2$s',
            'hours_and' => ' and ',
            'hours_range' => '%1$s to %2$s',
            'hours_pair' => '%1$s and %2$s',
            'day_mon' => 'Monday', 'day_tue' => 'Tuesday', 'day_wed' => 'Wednesday', 'day_thu' => 'Thursday',
            'day_fri' => 'Friday', 'day_sat' => 'Saturday', 'day_sun' => 'Sunday',
            'lb_consent' => 'Consent',
            'lb_precontractual' => 'Pre-contractual measures taken at your request',
            'lb_contract' => 'Performance of a contract',
            'lb_legal_obligation' => 'Legal obligation',
            'lb_legitimate_interest' => 'Legitimate interest',
            'lb_public_interest' => 'Task carried out in the public interest',
            'rt_6_months' => '6 months',
            'rt_1_year' => '1 year',
            'rt_2_years' => '2 years',
            'rt_3_years' => '3 years',
            'rt_5_years' => '5 years',
            'rt_until_unsubscribe' => 'Until unsubscription',
            'rt_contract_plus_3' => 'Contract duration + 3 years',
            'rt_until_account_deletion' => 'Until account deletion',
            'email' => 'Email',
            'tel' => 'Phone',
        ],
    ];

    /**
     * Greffes possibles pour un code postal
     *
     * @return string[]
     */
    public static function greffes_for($cp)
    {
        $cp = preg_replace('/\D/', '', (string) $cp);
        if (strlen($cp) < 2) {
            return [];
        }
        $dept = substr($cp, 0, 2);
        if ($dept === '97' || $dept === '98') {
            $dept = substr($cp, 0, 3);
        } elseif ($dept === '20') {
            // Corse : 200xx et 201xx = Corse-du-Sud, 202xx et 206xx = Haute-Corse
            $dept = (int) substr($cp, 0, 3) < 202 ? '2A' : '2B';
        }
        $g = self::GREFFES[$dept] ?? '';
        return $g === '' ? [] : (array) $g;
    }
}
