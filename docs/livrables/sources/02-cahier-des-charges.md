## Synthèse

Kinzo est un projet personnel d'Alexandre Kouziaeff, publié sous la marque Kouzia sur kinzo.kouzia.com. C'est un site gratuit pour tenir le journal de tout ce qu'on regarde, films, séries et anime dans un seul compte, puis le comparer avec ses amis et s'amuser de ses propres chiffres.

Il s'adresse d'abord à son auteur, qui l'utilisera seul pendant un mois, puis à toute personne qui suit des séries ou des anime, notamment les anciens utilisateurs de TV Time, fermé le 15 juillet 2026.

Le projet est réussi quand les critères de réception du cahier des charges fourni sont tous vérifiés, que chaque page pèse moins de 100 Ko hors affiches, que tout fonctionne sans JavaScript, que l'accessibilité WCAG 2.2 AA est prouvée par un audit et qu'aucun traceur n'est posé.

Le travail avance par versions : la V0, pour un usage personnel, est attendue vers le 14 janvier 2027. Suivent la V1 (entre amis), la V2 (anime) et la V3 (stats amusantes, badges, récap annuel), chacune lancée quand la précédente a fait ses preuves.

## Contexte et objectifs

Le suivi de ce qu'on regarde est éclaté : Letterboxd ne fait que les films, MyAnimeList et AniList que les anime, Trakt et Simkl sont en anglais, SensCritique vise la critique. TV Time a fermé le 15 juillet 2026, et aucun outil ne fait de la comparaison entre amis sa fonction principale.

Kinzo réunit les trois types d'œuvres dans un seul compte, met la comparaison entre profils au centre et préfère des statistiques amusantes aux critiques. Le site reste léger, gratuit, sans publicité ni pistage. Les fiches, affiches et durées viennent de TMDB, utilisé à titre non commercial avec son crédit sur chaque page ; AniList complétera les anime en V2.

De plus, cocher un épisode prend un clic, aucun cookie n'est posé hors de la connexion, et la V1 vise 20 comptes actifs.

## Publics

Le spectateur connecté est le public principal. En arrivant, il voit en un écran ce qu'il a en cours et coche l'épisode suivant sans chercher.

L'ami d'un utilisateur arrive avec la V1. Sur la page de comparaison, il voit en un écran ce qu'ils ont vu tous les deux, ce que chacun a vu seul, ce qu'ils pourraient regarder ensemble et leur pourcentage de compatibilité.

Le visiteur non connecté trouve sur l'accueil public ce que fait Kinzo et de quoi créer son compte.

## Fonctionnement du site

Chaque titre reçoit un statut (à voir, en cours, vu, en pause, abandonné), chaque épisode se coche, saison entière comprise, et les revisionnages sont comptés. La V0 apporte aussi la recherche unique, Ma liste, les statistiques de base, la protection contre les spoilers et l'annulation d'un cochage. Suivent les amis, la comparaison, les listes par genre, les imports, les notes sur 5 avec demi-points, les badges, les défis et le récap annuel.

Seuls l'accueil public et les pages légales sont indexés ; le reste est réservé aux comptes. Les affiches sont copiées sur le serveur (aucune adresse de visiteur ne part chez TMDB) et renouvelées tous les 6 mois.

Les données personnelles se limitent à l'e-mail, au pseudo, à un avatar dessiné (aucune photo), à l'historique, aux notes, aux avis et aux amitiés. L'inscription demande d'avoir 15 ans ou plus. Un compte inactif 3 ans est supprimé (avertissement 30 jours avant), les journaux techniques après 6 mois. Hors du projet : diffusion de vidéos, plateformes où regarder, critiques longues, fil public, application native, publicité, abonnement, revente de données.

Un tableau de bord d'administration, réservé à l'éditeur (son compte, protégé par un second facteur), montre si les e-mails partent, si les tâches planifiées et les sauvegardes se font, réunit la modération des signalements et garde un journal de ses actions ; il ne montre jamais l'historique d'un membre ni son adresse e-mail en entier. Il est livré avant l'envoi réel des e-mails.

## Hébergement

Kinzo est hébergé sur le serveur Linux de l'éditeur, sauvegardé chaque jour (copies gardées 30 jours), joint par un tunnel Cloudflare qui assure le HTTPS sans ouvrir de port. Les e-mails partent de kinzo@kouzia.com ; l'éditeur met en ligne d'après une procédure de Kouzia.

## Calendrier

- Décembre 2026 : cahier des charges, wireframes, direction artistique, chacun validé à son tour.
- Vers le 14 janvier 2027 : V0 développée, recettée et mise en ligne, puis un mois d'usage personnel.
- Ensuite, chaque version quand la précédente remplit ses critères : V1 en 6 semaines, V2 en 2, V3 en 4.

## Éléments à fournir

- Par l'éditeur, avant le développement de la V0 : la clé d'accès en lecture à l'API de TMDB.
- Avant la mise en ligne : SIRET, adresse et contact pour les mentions légales, accès à kinzo@kouzia.com, DNS de kinzo.kouzia.com.
- Après la mise en ligne : la vérification du site dans Google Search Console et Bing.
