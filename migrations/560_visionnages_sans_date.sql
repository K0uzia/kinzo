-- SPDX-License-Identifier: GPL-3.0-or-later
-- Visionnages importés sans date (décision du 2026-12-09, précise celle du 2026-12-07) : un épisode ou un film vu dont
-- l'export ne donne aucune date (MyAnimeList : statut En cours, En pause, Abandonné, ou fin incomplète) garde vu_le au
-- moment de l'import (ordre de l'historique) et visionnages.date_inconnue = 1. Il compte dans les totaux (temps, titres,
-- épisodes, « vu » du suivi), jamais dans une période : 7 derniers jours, mois et année de Mes stats, rythme, défis,
-- récap annuel (App\Suivi\Durees). 0 : date choisie ou date de la coche.
--
-- Reprise des imports déjà faits, sans rien deviner : seules les lignes encore gardées (imports de moins de
-- config import.conservation_jours) le disent. Un visionnage est marqué quand une ligne MyAnimeList importée sans date vise
-- le même titre, la même saison et le même épisode du même membre, et qu'il a été écrit pendant cet import (entre sa
-- création et sa fin) ; et seulement si ce titre, cette saison et cet épisode comptent, dans cette fenêtre, exactement
-- autant de visionnages que de lignes sans date de l'import (une coche à la main ou une ligne datée du même jour pendant
-- l'import : rien n'est marqué pour cet épisode). Restent non marqués : les visionnages d'imports déjà supprimés (seule
-- l'empreinte des lignes reste, dans import_faits) et ces cas ambigus.
-- Table de passage : MySQL refuse une mise à jour de visionnages qui relit visionnages dans sa condition.

ALTER TABLE visionnages ADD COLUMN date_inconnue INT NOT NULL DEFAULT 0;

CREATE TABLE reprise_sans_date (
  id INT NOT NULL PRIMARY KEY
){{engine}};

INSERT INTO reprise_sans_date (id)
SELECT DISTINCT v.id FROM visionnages v
  JOIN imports i ON i.membre_id = v.membre_id AND i.source = 'mal'
  JOIN import_titres t ON t.import_id = i.id AND t.media = v.media AND t.tmdb_id = v.tmdb_id
  JOIN import_lignes l ON l.titre_id = t.id AND l.sorte = 'vu' AND l.etat = 'importe' AND l.vu_le IS NULL
    AND COALESCE(l.saison, 0) = COALESCE(v.saison, 0) AND COALESCE(l.episode, 0) = COALESCE(v.episode, 0)
WHERE v.vu_le >= i.cree_le AND v.vu_le <= COALESCE(i.fini_le, i.maj_le)
  AND (SELECT COUNT(*) FROM visionnages w
        WHERE w.membre_id = v.membre_id AND w.media = v.media AND w.tmdb_id = v.tmdb_id
          AND COALESCE(w.saison, 0) = COALESCE(v.saison, 0) AND COALESCE(w.episode, 0) = COALESCE(v.episode, 0)
          AND w.vu_le >= i.cree_le AND w.vu_le <= COALESCE(i.fini_le, i.maj_le))
    = (SELECT COUNT(*) FROM import_lignes l2 JOIN import_titres t2 ON t2.id = l2.titre_id
        WHERE t2.import_id = i.id AND t2.media = v.media AND t2.tmdb_id = v.tmdb_id
          AND l2.sorte = 'vu' AND l2.etat = 'importe' AND l2.vu_le IS NULL
          AND COALESCE(l2.saison, 0) = COALESCE(v.saison, 0) AND COALESCE(l2.episode, 0) = COALESCE(v.episode, 0));

UPDATE visionnages SET date_inconnue = 1 WHERE id IN (SELECT id FROM reprise_sans_date);

DROP TABLE reprise_sans_date;
