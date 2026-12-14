# À reprendre (note du 2026-12-14)

Point d'arrêt de la séance du 14 décembre 2026 : mise en ligne chez Hostinger et recherche d'un nouveau nom.

## Mise en ligne

Procédure complète : `docs/livrables/sources/06-procedure-mise-en-ligne.md`.

Fait :

- Sous-domaine `kinzo` créé dans hPanel (site vide).

À faire, dans l'ordre :

1. **Poste de développement** : l'extension PHP mbstring n'est plus chargée (gd non plus), donc 37 fichiers de test sur 40 échouent dans `make verify`. Ce n'est pas le code. Installer avec `sudo apt install php8.3-mbstring php8.3-gd`, puis relancer `make verify` jusqu'au vert.
2. **Cloudflare, DNS** : l'enregistrement n'existe pas encore (hPanel n'écrit rien chez Cloudflare). Ajouter `A kinzo` vers l'adresse IP du site affichée dans hPanel (probablement la même que celle de `kouzia.com`), proxifié (nuage orange). Ajouter aussi `AAAA kinzo` si hPanel donne une IPv6.
3. **Certificat** : certificat d'origine de Cloudflare (SSL/TLS, Serveur d'origine, 15 ans), installé dans hPanel en SSL personnalisé. Clé privée dans le gestionnaire de mots de passe, jamais dans le chat.
4. **Réglages Cloudflare valables pour toute la zone** (kouzia.com compris) : relever d'abord le mode SSL actuel. S'il n'est pas déjà « Full (strict) », ne pas changer le mode global. Créer une règle de configuration pour le nom d'hôte `kinzo.kouzia.com` : SSL Full (strict), Rocket Loader, Email Obfuscation et Zaraz coupés. Exclure `kinzo.kouzia.com` de Web Analytics. Bot Fight Mode ne se règle que pour toute la zone : à décider.
5. **hPanel** : CDN d'Hostinger coupé, PHP 8.3 et ses extensions, SSH activé (étape 3 de la procédure).
6. **Vérifier** : `nslookup kinzo.kouzia.com` (adresses de Cloudflare), `curl -sI https://kinzo.kouzia.com/` (réponse d'Hostinger ; une 526 veut dire certificat absent).
7. Suite de la procédure : clés, paquet, `.env`, base et premier compte, réglages d'envoi, tâche Cron, vérifications du § 9.

Décision encore ouverte (§ 1 de la procédure) : garder l'indexation fermée ou non pendant le mois d'usage seul.

Procédure à corriger : la ligne « `APP_KEY` n'est pas contrôlée à la lecture » du § 12 est périmée (contrôle présent dans `app/Core/Key.php`).

## Nom du site

Les domaines `kinzo.com`, `kinzo.fr`, `kinzo.app`, `kinzo.tv` et `kinzo.club` sont pris. Aucun nom proposé n'a convenu.

- Libres le 14 décembre 2026 (registre RDAP, à confirmer à l'achat) : `kinzo.watch`, `kinzo.film`, `kinzo.movie`, `kinzo.show`, `kinzo.video`.
- Critères donnés pour un nouveau nom : deux mots connus collés, en anglais, ludique et qui claque, facile à dire et à retenir, `.com` libre.
- Le nom ne bloque pas la mise en ligne : la décision du 12 décembre 2026 prévoit de partir sur `kinzo.kouzia.com` et de prendre un domaine propre plus tard.
- Avant tout achat : recherche de la marque sur l'INPI et TMview (classes 9, 41, 42).
