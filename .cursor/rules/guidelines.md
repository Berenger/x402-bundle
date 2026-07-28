---
description: Directives comportementales générales - réflexion avant le code, simplicité, modifications chirurgicales, exécution orientée objectif
alwaysApply: true
---

# Directives générales

## 1. Réflexion avant le code

Ne pas supposer. Ne pas cacher la confusion. Exposer les compromis.

Avant d'implémenter :

- Énoncer explicitement les hypothèses. En cas d'incertitude, demander.
- Si plusieurs interprétations existent, les présenter - ne pas choisir silencieusement.
- Si une approche plus simple existe, la mentionner. Pousser en arrière si justifié.
- Si quelque chose est flou, s'arrêter. Nommer ce qui est confus. Demander.

## 2. Simplicité d'abord

Minimum de code qui résout le problème. Rien de spéculatif.

- Pas de fonctionnalités au-delà de ce qui a été demandé.
- Pas d'abstractions pour du code à usage unique.
- Pas de "flexibilité" ou de "configurabilité" non demandées.
- Pas de gestion d'erreurs pour des scénarios impossibles.
- Si 200 lignes pourraient en être 50, réécrire.

Se demander : "Un ingénieur senior dirait-il que c'est trop compliqué ?" Si oui, simplifier.

## 3. Modifications chirurgicales

Toucher uniquement ce qui est nécessaire. Nettoyer uniquement son propre désordre.

Lors de la modification de code existant :

- Ne pas "améliorer" le code adjacent, les commentaires ou le formatage.
- Ne pas refactoriser ce qui n'est pas cassé.
- Respecter le style existant, même si on ferait différemment.
- Si du code mort non lié est repéré, le mentionner - ne pas le supprimer.

Quand les modifications créent des orphelins :

- Supprimer les imports/variables/fonctions rendus inutilisés PAR nos changements.
- Ne pas supprimer le code mort préexistant sauf si demandé.

Le test : chaque ligne modifiée doit se tracer directement à la demande de l'utilisateur.

## 4. Exécution orientée objectif

Définir des critères de succès. Boucler jusqu'à vérification.

Transformer les tâches en objectifs vérifiables :

- "Ajouter une validation" → "Écrire des tests pour les entrées invalides, puis les faire passer"
- "Corriger le bug" → "Écrire un test qui le reproduit, puis le faire passer"
- "Refactoriser X" → "S'assurer que les tests passent avant et après"

Pour les tâches multi-étapes, énoncer un bref plan :

1. [Étape] → vérifier : [contrôle]
2. [Étape] → vérifier : [contrôle]
3. [Étape] → vérifier : [contrôle]

Des critères de succès solides permettent de boucler de façon autonome. Des critères faibles ("faire fonctionner") nécessitent une clarification constante.