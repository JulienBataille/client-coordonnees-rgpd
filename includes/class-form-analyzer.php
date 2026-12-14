<?php
/**
 * Analyseur intelligent des champs de formulaires
 * Détecte les catégories RGPD à partir des libellés
 */
defined('ABSPATH') || exit;

class CCRGPD_Form_Analyzer
{
    /**
     * Mapping des mots-clés vers les catégories RGPD
     * L'ordre est important : les catégories plus spécifiques sont testées en premier
     */
    private const CATEGORIES = [
        'documents' => [
            'label' => 'Documents officiels',
            'keywords' => ['permis', 'conduire', 'carte identite', 'carte d\'identite', 'passeport', 'piece identite', 'pièce identité', 'justificatif', 'attestation', 'certificat', 'diplome', 'diplôme', 'licence'],
            'icon' => '📄',
        ],
        'entreprise' => [
            'label' => 'Données professionnelles',
            'keywords' => ['societe', 'société', 'entreprise', 'company', 'siret', 'siren', 'tva', 'fonction', 'poste', 'job', 'service', 'departement', 'professionnel', 'professionnelle', 'employeur', 'cv', 'curriculum'],
            'icon' => '🏢',
        ],
        'naissance' => [
            'label' => 'Date de naissance',
            'keywords' => ['naissance', 'birth', 'birthdate', 'birthday', 'anniversaire', 'age', 'âge', 'date de naissance', 'né le', 'née le'],
            'icon' => '🎂',
        ],
        // Catégorie large qui regroupe identité + coordonnées
        'identite' => [
            'label' => 'Identité et coordonnées',
            'keywords' => [
                // Identité (attention: "nom" seul match "nom d'utilisateur", donc on utilise des termes plus spécifiques)
                'prenom', 'prénom', 'firstname', 'lastname', 'nom de famille', 'civilite', 'civilité', 'genre', 'sexe', 'mme', 'mr', 'monsieur', 'madame', 'famille',
                // Email
                'email', 'mail', 'courriel', 'e-mail',
                // Téléphone
                'telephone', 'téléphone', 'phone', 'tel', 'mobile', 'portable', 'fax', 'gsm',
                // Adresse
                'adresse', 'address', 'rue', 'street', 'ville', 'commune', 'city', 'code postal', 'cp', 'zip', 'pays', 'country', 'region', 'région', 'cedex', 'postale'
            ],
            'icon' => '👤',
        ],
        // Champs que les mots-clés ne classent pas (dates, nombre de personnes, formule, choix...) :
        // publiés sous leur libellé plutôt qu'omis de la politique
        'demande' => [
            'label' => 'Informations sur votre demande',
            'keywords' => [],
            'icon' => '📝',
        ],
    ];

    /** Finalité proposée quand le nom du formulaire ne correspond à aucune suggestion */
    public const GENERIC_PURPOSE = 'Répondre à votre demande';

    /** Ordre d'affichage des catégories dans la politique */
    private const DISPLAY_ORDER = ['identite', 'entreprise', 'naissance', 'documents', 'demande'];

    /**
     * Champs de contenu libre (message, objet, précisions...) : publiés sous « Informations sur votre demande »,
     * sans être signalés comme non catégorisés
     */
    private const CONTENT_KEYWORDS = [
        'message', 'commentaire', 'comment', 'sujet', 'objet', 'subject', 'question',
        'demande', 'description', 'detail', 'détail', 'information', 'info', 'precision', 'précision',
        'projet', 'titre',
    ];

    /**
     * Mots-clés à ignorer (champs techniques, sans donnée à publier)
     */
    private const IGNORED_KEYWORDS = [
        'consentement', 'rgpd', 'gdpr', 'accepte', 'accept', 'conditions', 'cgu', 'declaration', 'déclaration',
        'captcha', 'recaptcha', 'securite', 'sécurité', 'verification', 'vérification',
        'fichier', 'file', 'attachment', 'piece jointe', 'pièce jointe', 'upload', 'telecharger',
        'newsletter', 'inscription', 'abonnement', 'submit', 'envoyer', 'send', 'inscrire',
        'hidden', 'honeypot', 'page', 'url', 'site',
        // Données de connexion (anonymes ou hashées)
        'mot de passe', 'password', 'login', 'identifiant', 'username', 'pseudo', 'utilisateur',
    ];

    /**
     * Types de blocs/champs à ignorer par défaut
     */
    private const IGNORED_TYPES = [
        'submit', 'captcha', 'consent', 'gdpr', 'hidden', 'page-break', 
        'section', 'html', 'divider', 'separator', 'step', 'group',
        'password', // Hashé, pas une donnée personnelle
    ];

    /**
     * Types de champs dont la nature ne dépend pas du libellé.
     * « Adresse professionnelle » dans un champ e-mail est une adresse e-mail, pas une adresse postale.
     */
    private const TYPED_FIELDS = [
        'email' => 'adresse e-mail',
        'phone' => 'téléphone',
        'tel' => 'téléphone',
        'name' => 'nom et prénom',
        'address' => 'adresse postale',
    ];

    /**
     * Analyse un ensemble de champs et retourne les catégories RGPD détectées
     * 
     * @param array $fields Tableau de champs avec 'label' et 'type'
     * @return array ['categories' => [...], 'unrecognized' => [...], 'ignored' => [...]]
     */
    public static function analyze($fields)
    {
        $result = [
            'categories' => [],  // Catégories détectées avec leurs champs
            'unrecognized' => [], // Champs non reconnus (à signaler)
            'ignored' => [],      // Champs ignorés (message, consentement, etc.)
        ];

        foreach ($fields as $field) {
            $label = $field['label'] ?? '';
            $type = $field['type'] ?? '';
            
            // Ignorer les types de champs non pertinents
            if (self::isIgnoredType($type)) {
                $result['ignored'][] = $field;
                continue;
            }

            // Le type prime sur le libellé (e-mail, téléphone, nom, adresse), avant le filtre des mots-clés ignorés :
            // un champ e-mail libellé « E-mail pour la newsletter » reste une donnée personnelle
            $typed = self::TYPED_FIELDS[strtolower(trim($type))] ?? null;
            if ($typed !== null) {
                if (!isset($result['categories']['identite'])) {
                    $result['categories']['identite'] = [
                        'info' => self::CATEGORIES['identite'],
                        'fields' => [],
                    ];
                }
                if (!in_array($typed, $result['categories']['identite']['fields'], true)) {
                    $result['categories']['identite']['fields'][] = $typed;
                }
                continue;
            }

            // Ignorer les champs avec des mots-clés non pertinents
            if (self::isIgnoredLabel($label)) {
                $result['ignored'][] = $field;
                continue;
            }
            
            // « Nom », « Votre nom », « Nom complet » : identité (« nom » seul n'est pas un mot-clé, à cause de « nom de la société »)
            if (preg_match('/^(votre )?nom( complet| de famille)?$/', self::normalize($label))) {
                if (!isset($result['categories']['identite'])) {
                    $result['categories']['identite'] = [
                        'info' => self::CATEGORIES['identite'],
                        'fields' => [],
                    ];
                }
                if (!in_array($label, $result['categories']['identite']['fields'], true)) {
                    $result['categories']['identite']['fields'][] = $label;
                }
                continue;
            }

            // Détecter la catégorie
            $category = self::detectCategory($label, $type);
            
            if ($category) {
                if (!isset($result['categories'][$category])) {
                    $result['categories'][$category] = [
                        'info' => self::CATEGORIES[$category],
                        'fields' => [],
                    ];
                }
                // Stocker le label tel quel (pas le type !)
                $fieldLabel = $label ?: self::getDefaultLabelForType($type);
                if (!in_array($fieldLabel, $result['categories'][$category]['fields'])) {
                    $result['categories'][$category]['fields'][] = $fieldLabel;
                }
            } else {
                // Contenu libre (message, objet...) : publié sans alerte. Autre champ non reconnu : publié
                // sous « Informations sur votre demande » et signalé pour relecture (donnée sensible, autre catégorie)
                if (!self::isContentLabel($label)) {
                    $result['unrecognized'][] = $field;
                }
                $fieldLabel = $label ?: self::getDefaultLabelForType($type);
                if (!isset($result['categories']['demande'])) {
                    $result['categories']['demande'] = [
                        'info' => self::CATEGORIES['demande'],
                        'fields' => [],
                    ];
                }
                if (!in_array($fieldLabel, $result['categories']['demande']['fields'], true)) {
                    $result['categories']['demande']['fields'][] = $fieldLabel;
                }
            }
        }

        // Ordre stable : identité d'abord, informations sur la demande en dernier
        $ordered = [];
        foreach (self::DISPLAY_ORDER as $key) {
            if (isset($result['categories'][$key])) $ordered[$key] = $result['categories'][$key];
        }
        $result['categories'] = $ordered + $result['categories'];

        return $result;
    }

    /** Libellé d'un champ de contenu libre (message, objet, précisions...) */
    private static function isContentLabel($label)
    {
        $normalized = self::normalize($label);
        foreach (self::CONTENT_KEYWORDS as $kw) {
            if (self::hasWord($normalized, self::normalize($kw), true)) return true;
        }
        return false;
    }

    /**
     * Retourne un label par défaut pour un type de champ
     */
    private static function getDefaultLabelForType($type)
    {
        $defaults = [
            'email' => 'email',
            'phone' => 'téléphone',
            'tel' => 'téléphone',
            'name' => 'nom',
            'address' => 'adresse',
            'date' => 'date',
            'text' => 'texte',
            'textarea' => 'texte',
            'password' => 'mot de passe',
            'upload' => 'fichier téléversé',
        ];
        return $defaults[strtolower($type)] ?? $type;
    }

    /**
     * Détecte la catégorie d'un champ à partir de son libellé et type
     */
    private static function detectCategory($label, $type)
    {
        $normalized = self::normalize($label);
        $normalizedType = self::normalize($type);
        
        // Parcourir les catégories dans l'ordre
        foreach (self::CATEGORIES as $catKey => $catData) {
            foreach ($catData['keywords'] as $keyword) {
                $normalizedKeyword = self::normalize($keyword);
                
                // Vérifier dans le libellé, mot entier (pluriel admis) : « age » ne doit pas être trouvé dans « bagages »,
                // ni « tel » dans « hôtel », ni « mme » dans « programme »
                if ($normalized && self::hasWord($normalized, $normalizedKeyword)) {
                    return $catKey;
                }
            }
        }
        
        // Fallback : détecter par type de champ standard
        return self::detectByType($type);
    }

    /**
     * Détection par type de champ (fallback)
     */
    private static function detectByType($type)
    {
        $typeMap = [
            'email' => 'identite',
            'phone' => 'identite',
            'tel' => 'identite',
            'name' => 'identite',
            'address' => 'identite',
            'text' => null, // Trop générique
            'textarea' => null,
            'date' => null, // Pourrait être naissance ou autre
            'number' => null,
            'select' => null,
            'radio' => null,
            'checkbox' => null,
            'password' => null, // Hashé, pas une donnée personnelle
            'upload' => null, // Trop générique
        ];
        
        $normalizedType = strtolower(trim($type));
        return $typeMap[$normalizedType] ?? null;
    }

    /**
     * Vérifie si un type de champ doit être ignoré
     */
    private static function isIgnoredType($type)
    {
        $normalizedType = self::normalize($type);
        foreach (self::IGNORED_TYPES as $ignored) {
            if (strpos($normalizedType, self::normalize($ignored)) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Vérifie si un libellé contient des mots-clés à ignorer
     */
    private static function isIgnoredLabel($label)
    {
        $normalized = self::normalize($label);
        if (empty($normalized)) return false;
        
        foreach (self::IGNORED_KEYWORDS as $ignored) {
            // Début de mot : « info » couvre « informations », mais « file » n'est plus trouvé dans « profile »
            if (self::hasWord($normalized, self::normalize($ignored), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Le mot-clé (déjà normalisé) figure-t-il dans le texte normalisé comme mot entier, pluriel en s ou x admis ?
     * Avec $prefix, il suffit qu'un mot commence par le mot-clé.
     */
    private static function hasWord($normalized, $keyword, $prefix = false)
    {
        if ($normalized === '' || $keyword === '') return false;
        $re = '/(?<![a-z0-9])' . preg_quote($keyword, '/') . ($prefix ? '' : '(?:s|x)?(?![a-z0-9])') . '/';
        return (bool) preg_match($re, $normalized);
    }

    /**
     * Normalise une chaîne pour la comparaison
     * Minuscules, sans accents, sans caractères spéciaux
     */
    private static function normalize($str)
    {
        $str = mb_strtolower(trim($str), 'UTF-8');
        
        // Supprimer les accents
        $accents = [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'é' => 'e',
            'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'ç' => 'c', 'ñ' => 'n',
        ];
        $str = strtr($str, $accents);
        
        // Garder seulement lettres, chiffres et espaces
        $str = preg_replace('/[^a-z0-9\s]/', ' ', $str);
        $str = preg_replace('/\s+/', ' ', $str);
        
        return trim($str);
    }

    /**
     * Génère le texte pour les mentions légales
     * Format liste avec catégories en gras et retours à la ligne
     */
    public static function generateLegalText($analysis)
    {
        if (empty($analysis['categories'])) {
            return '';
        }

        $lines = [];
        foreach ($analysis['categories'] as $catKey => $catData) {
            $label = $catData['info']['label'];
            
            // Nettoyer et simplifier les labels des champs
            $fieldLabels = self::simplifyFieldLabels($catData['fields']);
            
            // Format : "**Catégorie** : champ1, champ2"
            $lines[] = '<strong>' . esc_html($label) . '</strong> : ' . esc_html(implode(', ', $fieldLabels));
        }

        return implode('<br>', $lines);
    }
    
    /**
     * Simplifie les labels de champs pour éviter les redondances
     * Ex: "adresse postale, ville, code postal" → "adresse postale"
     */
    /** Libellé en minuscules, sigles conservés (CV, SIRET, TVA...) */
    private static function lower_label($label)
    {
        $lower = mb_strtolower(trim((string) $label), 'UTF-8');
        return preg_replace_callback('/\\b(cv|siret|siren|tva|rcs|rib|iban|ape|naf)\\b/u', function ($m) { return strtoupper($m[1]); }, $lower);
    }

    private static function simplifyFieldLabels($fields)
    {
        $simplified = [];
        $hasAddress = false;
        $hasName = false;
        $hasEmail = false;
        $emailKeywords = ['mail', 'email', 'courriel'];
        
        // Mots-clés pour regrouper. Pas « pays » ni « country » : un pays ou un département seul n'est pas une adresse postale
        // (les sous-champs d'un champ adresse sont déjà regroupés par leur type dans analyze())
        $addressKeywords = ['adresse', 'ville', 'commune', 'city', 'code postal', 'cp', 'zip', 'rue', 'street', 'postale'];
        // « Adresse postale » seulement si une rue ou une adresse est demandée : une commune ou une ville seule s'écrit telle quelle
        $streetKeywords = ['adresse', 'address', 'rue', 'street', 'postale'];
        $nameKeywords = ['prénom', 'prenom', 'nom de famille', 'firstname', 'lastname'];
        
        $match = function ($text, $keywords) {
            foreach ($keywords as $kw) {
                if (self::hasWord($text, self::normalize($kw))) return true;
            }
            return false;
        };

        $hasStreet = false;
        foreach ($fields as $field) {
            $n = self::normalize($field);
            if ($match($n, $streetKeywords) && !$match($n, $emailKeywords)) {
                $hasStreet = true;
                break;
            }
        }

        foreach ($fields as $field) {
            $lower = self::lower_label($field);
            $norm = self::normalize($field);

            // E-mail en premier : « Adresse e-mail » ne doit pas devenir « adresse postale »
            if ($match($norm, $emailKeywords)) {
                if (!$hasEmail) {
                    $simplified[] = 'adresse e-mail';
                    $hasEmail = true;
                }
                continue;
            }
            
            // Vérifier si c'est un champ d'adresse
            if ($hasStreet && $match($norm, $addressKeywords)) {
                if (!$hasAddress) {
                    $simplified[] = 'adresse postale';
                    $hasAddress = true;
                }
                continue;
            }
            
            // Vérifier si c'est un champ nom/prénom
            $isName = false;
            
            // Cas spécial : "nom" exactement (mais pas "nom d'utilisateur", "nom de société", etc.)
            if (preg_match('/^(votre )?nom( complet| de famille)?$/', $norm)) {
                $isName = true;
            }
            
            // Sinon vérifier les autres keywords
            if (!$isName) {
                $isName = $match($norm, $nameKeywords);
            }
            
            if ($isName) {
                if (!$hasName) {
                    $simplified[] = 'nom et prénom';
                    $hasName = true;
                }
                continue;
            }
            
            // Sinon garder tel quel
            $simplified[] = $lower;
        }
        
        return array_unique($simplified);
    }

    /**
     * Génère le HTML pour l'affichage admin
     */
    public static function generateAdminHtml($analysis)
    {
        $html = '<div class="rgpd-analysis">';
        
        if (!empty($analysis['categories'])) {
            $html .= '<div class="categories-detected">';
            foreach ($analysis['categories'] as $catKey => $catData) {
                $icon = $catData['info']['icon'];
                $label = $catData['info']['label'];
                $fields = implode(', ', $catData['fields']);
                $html .= '<span class="category-tag" title="' . esc_attr($fields) . '">';
                $html .= $icon . ' ' . esc_html($label);
                $html .= '</span> ';
            }
            $html .= '</div>';
        }
        
        if (!empty($analysis['unrecognized'])) {
            $html .= '<div class="unrecognized-warning">';
            $labels = array_map(function($f) { 
                return $f['label'] ?: $f['type']; 
            }, $analysis['unrecognized']);
            $html .= '⚠️ Non catégorisés : ' . esc_html(implode(', ', $labels));
            $html .= '</div>';
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Retourne les catégories disponibles (pour référence)
     */
    public static function getCategories()
    {
        return self::CATEGORIES;
    }
    
    /**
     * Suggestions RGPD basées sur le nom du formulaire.
     * Bases légales : un devis ou une candidature relèvent de mesures précontractuelles (art. 6.1.b),
     * une réponse à une prise de contact de l'intérêt légitime ; le consentement est réservé à ce qui
     * dépend d'une case cochée (newsletter, témoignage publié).
     */
    private const FORM_SUGGESTIONS = [
        'devis' => ['purpose' => 'Établir un devis personnalisé', 'legal_basis' => 'precontractual', 'retention' => '3_years'],
        'candidature' => ['purpose' => 'Traiter votre candidature', 'legal_basis' => 'precontractual', 'retention' => '2_years'],
        'recrutement' => ['purpose' => 'Traiter votre candidature', 'legal_basis' => 'precontractual', 'retention' => '2_years'],
        'cv' => ['purpose' => 'Traiter votre candidature', 'legal_basis' => 'precontractual', 'retention' => '2_years'],
        'emploi' => ['purpose' => 'Traiter votre candidature', 'legal_basis' => 'precontractual', 'retention' => '2_years'],
        // Avant « inscription » : le mot-clé est recherché en début de mot, mais l'ordre reste la règle
        'desinscription' => ['purpose' => 'Traiter votre demande de désinscription', 'legal_basis' => 'legal_obligation', 'retention' => '1_year'],
        'newsletter' => ['purpose' => 'Envoyer notre newsletter', 'legal_basis' => 'consent', 'retention' => 'until_unsubscribe'],
        'inscription' => ['purpose' => 'Gérer votre compte utilisateur', 'legal_basis' => 'contract', 'retention' => 'until_account_deletion'],
        'compte' => ['purpose' => 'Gérer votre compte utilisateur', 'legal_basis' => 'contract', 'retention' => 'until_account_deletion'],
        'register' => ['purpose' => 'Gérer votre compte utilisateur', 'legal_basis' => 'contract', 'retention' => 'until_account_deletion'],
        'reservation' => ['purpose' => 'Traiter votre réservation', 'legal_basis' => 'contract', 'retention' => '3_years'],
        'booking' => ['purpose' => 'Traiter votre réservation', 'legal_basis' => 'contract', 'retention' => '3_years'],
        'commande' => ['purpose' => 'Traiter votre commande', 'legal_basis' => 'contract', 'retention' => '3_years'],
        'order' => ['purpose' => 'Traiter votre commande', 'legal_basis' => 'contract', 'retention' => '3_years'],
        'rappel' => ['purpose' => 'Vous recontacter suite à votre demande', 'legal_basis' => 'precontractual', 'retention' => '3_years'],
        'callback' => ['purpose' => 'Vous recontacter suite à votre demande', 'legal_basis' => 'precontractual', 'retention' => '3_years'],
        'temoignage' => ['purpose' => 'Recueillir et publier votre témoignage', 'legal_basis' => 'consent', 'retention' => '3_years'],
        'avis' => ['purpose' => 'Recueillir votre avis et améliorer nos services', 'legal_basis' => 'legitimate_interest', 'retention' => '3_years'],
        'satisfaction' => ['purpose' => 'Mesurer votre satisfaction et améliorer nos services', 'legal_basis' => 'legitimate_interest', 'retention' => '3_years'],
        'contact' => ['purpose' => 'Répondre à votre demande de contact', 'legal_basis' => 'legitimate_interest', 'retention' => '3_years'],
    ];

    /** Bases remplacées par « mission d'intérêt public » pour une collectivité */
    private const PUBLIC_BODY_BASES = ['legitimate_interest', 'precontractual'];

    /**
     * Retourne les suggestions RGPD basées sur le nom du formulaire
     *
     * @param string $formName Nom du formulaire
     * @return array ['purpose', 'legal_basis', 'retention']
     */
    public static function getSuggestions($formName)
    {
        $normalized = self::normalize($formName);
        $found = null;

        foreach (self::FORM_SUGGESTIONS as $keyword => $suggestions) {
            // Début de mot uniquement : « desinscription » ne doit pas déclencher « inscription »
            if (preg_match('/\\b' . preg_quote($keyword, '/') . '/', $normalized)) {
                $found = $suggestions;
                break;
            }
        }

        // Valeurs par défaut si aucune correspondance
        $found = $found ?: ['purpose' => self::GENERIC_PURPOSE, 'legal_basis' => 'legitimate_interest', 'retention' => '3_years'];

        // Collectivité : la plupart des traitements relèvent de sa mission d'intérêt public (art. 6.1.e)
        if (get_option('client_profile') === 'collectivite' && in_array($found['legal_basis'], self::PUBLIC_BODY_BASES, true)) {
            $found['legal_basis'] = 'public_interest';
        }

        return $found;
    }

    /** Le formulaire comporte-t-il une case de consentement ? */
    public static function hasConsentField($fields)
    {
        foreach ((array) $fields as $field) {
            $type = strtolower(is_array($field) ? (string) ($field['type'] ?? '') : (string) $field);
            if (in_array($type, CCRGPD_Constants::CONSENT_FIELD_TYPES, true)) {
                return true;
            }
        }
        return false;
    }
}
