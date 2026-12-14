# Normaliseur de noms de personnes

> 🇬🇧 [English version](../en/index.md)

`PersonNameNormalizer` découpe un nom de personne en civilité, prénom(s), nom et suffixe.

## Comment il lit un nom

1. La valeur est nettoyée (encodage lu en Windows-1252 quand il est invalide, espaces Unicode, ponctuation typographique,
   ponctuation isolée autour des mots, autres caractères) ; un point entre deux noms les sépare (`Jean.Dupont`).
2. Une société est rejetée (« SARL Dupont », « Cabinet Martin ») : `not_a_person` ; plusieurs personnes aussi
   (« Jean & Marie Dupont », « M. Dupont / Mme Martin ») : `several_persons`.
3. Les civilités en tête (« M. », « Mme », « Dr », « M. et Mme ») et un suffixe en fin (« Jr », « III », « fils ») sont
   extraits.
4. Une virgule sépare le nom des prénoms : « DUPONT, Jean », « Dupont Jr, M. Jean ».
5. Sinon, chaque découpage des mots est évalué — prénoms puis nom, et nom puis prénoms — avec :
   - les fréquences de chaque mot comme prénom et comme nom (dictionnaires de 48 000 noms) ;
   - la casse : un mot en majuscules dans une valeur en casse mixte (« DUPONT Jean ») est un nom ;
   - les particules (« de », « du », « van », « von », « di », « dos », « Le », « Ben », « El », « Ould »…), qui
     commencent un nom — sauf une particule en tête de valeur qui est aussi un prénom courant (« Ben Affleck »,
     « Al Pacino ») ;
   - une pénalité pour les noms composés sans trait d'union, plus rares que plusieurs prénoms.
6. Le meilleur découpage l'emporte ; sa **confiance** est sa probabilité parmi tous les découpages.

Un mot seul est un nom, sauf s'il est clairement un prénom (« Yasmine »). Une initiale (« J. ») est un prénom.

## Paramètres

| Paramètre          | Type        | Défaut   | Description                                                                         |
|--------------------|-------------|----------|-------------------------------------------------------------------------------------|
| `$part`            | `NamePart`  | `All`    | Résultat, voir ci-dessous.                                                          |
| `$order`           | `NameOrder` | `Auto`   | `Auto` (par valeur), `FirstLast` (« Jean Dupont ») ou `LastFirst` (« Dupont Jean »). |
| `$firstNameCase`   | `NameCase`  | `Proper` | `Proper` (« Jean-Pierre »), `Upper` ou `Keep` (tel qu'écrit).                       |
| `$lastNameCase`    | `NameCase`  | `Proper` | `Proper` (« de La Fontaine », « O'Brien », « McDonald »), `Upper` ou `Keep`.        |
| `$minConfidence`   | `float`     | `0.0`    | En dessous, la lecture est ambiguë.                                                 |
| `$onAmbiguous`     | `OnInvalid` | `Pass`   | Lecture ambiguë : `Pass` (garder la meilleure), `Null` ou `Error`.                  |
| `$detectCompanies` | `bool`      | `true`   | Rejeter les noms de sociétés.                                                       |
| `$inferGenderFromFirstName` | `bool` | `false` | Sans civilité, déduire le genre d'un prénom donné à un sexe à 90 % ou plus. |
| `$onInvalid`       | `OnInvalid` | `Error`  | Pas un nom de personne : `Error`, `Null` ou `Pass` (la valeur inchangée).           |

| `$part` (`NamePart`)      | Résultat                                                                              |
|---------------------------|---------------------------------------------------------------------------------------|
| `All` (`all`)             | `['title', 'first_name', 'last_name', 'suffix', 'gender', 'order', 'confidence']`     |
| `Object` (`object`)       | Un `PersonName`                                                                       |
| `FirstName`, `LastName`, `Title`, `Gender` | Une partie                                                           |
| `FullName` (`full_name`)  | « Jean Dupont »                                                                       |

`gender` vient de la civilité (`Mme`, `M.`). Un prénom ne prouve pas le genre, qui est une donnée personnelle : il n'en
est déduit, comme une statistique (prénom donné à un sexe à 90 % ou plus), qu'avec `$inferGenderFromFirstName`.

## Noms ambigus

Quand chaque mot peut être un prénom et un nom (« Laurent Bernard »), les fréquences tranchent mais la confiance est
faible (ici 0,62). Pour revoir ces noms plutôt que deviner, fixez un seuil :

```php
new PersonNameNormalizer(minConfidence: 0.8, onAmbiguous: OnInvalid::Error);
```

Quand un fichier suit un ordre connu, donnez-le : `order: NameOrder::LastFirst`. C'est aussi la façon de lire les noms
écrits nom de famille en premier avec des prénoms intermédiaires, comme les noms vietnamiens (« NGUYEN Van Anh »), où
« Van » n'est pas une particule.

## Erreurs

`invalid_person_name`, avec le motif `reason` : `not_a_person`, `several_persons`, `no_name` (civilités seules) ou
`ambiguous` (avec la `confidence`).

## Dictionnaire

`NameDictionary::lookup(NameDictionary::key('Marie'))` donne les fréquences d'un nom comme prénom et comme nom (pour
100 millions) et la part de femmes parmi les personnes qui portent ce prénom. Voir [NOTICE](../../NOTICE) pour les sources
et leurs licences.
