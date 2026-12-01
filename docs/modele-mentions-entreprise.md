# Modèle : informations de l'entreprise, à ajouter le jour où elle existe

Le 01/12/2026, les mentions d'entreprise ont été retirées du site, faute de structure. Ce fichier contient les textes
prêts à remplir pour les remettre. Remplacez chaque `[…]` par l'information réelle.

## 1. Mentions légales

Où : Admin › Textes du site › Pages légales › **Mentions légales**. Remplacez la phrase « KIINI SAWA est un projet
indépendant, en cours de création. » par :

```
KIINI SAWA est édité par [nom de l'entreprise], [forme : par exemple « entreprise individuelle enregistrée au Ghana »],
enregistrée sous le numéro [numéro d'enregistrement], dont l'adresse est [adresse complète].
Numéro fiscal : [numéro fiscal, s'il existe].
Responsable de la publication : [nom de la personne responsable, ou nom de l'entreprise].
```

Puis « Enregistrer le brouillon », relire l'aperçu, « Publier ».

## 2. Politique de confidentialité

Où : Admin › Textes du site › Pages légales › **Politique de confidentialité**, section « Responsable du traitement ».
Remplacez « L'équipe KIINI SAWA » par :

```
[nom de l'entreprise], [adresse complète]
```

## 3. Conditions d'utilisation (facultatif, à voir avec un juriste)

Où : Admin › Textes du site › Pages légales › **Conditions générales d'utilisation**, section « 11. Litiges ». On peut
ajouter avant la phrase existante :

```
Les présentes conditions sont soumises au droit [pays].
```

## 4. Reçus PDF

Les reçus (abonnement et organisation) ne sont pas modifiables dans l'administration : demandez-le à l'IA ou au
développeur. Fichiers : `templates/abonnement/receipt.html.twig`, `templates/organisation/receipt.html.twig`. On y
ajoute, au-dessus de « contact@kiinisawa.com », le nom, l'adresse et le numéro d'enregistrement de l'entreprise, et en
bas la mention de TVA ou de taxe qui s'applique selon le pays.

## Avant de s'inscrire sur une plateforme de paiement

Les plateformes (Paddle, Notch Pay, Campay, Flutterwave…) vérifient que les mentions légales nomment le vendeur et son
adresse. Faire l'étape 1 avant de remplir leur formulaire.
