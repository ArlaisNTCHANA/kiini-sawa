<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le livre, source unique, étape 2 (04/12/2026, accord du fondateur : « Oui, lance l'étape 2 »).
 *
 * Dans les leçons des parcours de plan, chaque passage recopié du livre KIINI devient une ligne `[[livre:cle]]` : la
 * leçon affiche le passage tel qu'il est écrit dans le livre (content/livre/extraits.json) et suit ses corrections.
 *
 * Seul un passage encore intact change : il doit former des paragraphes entiers, mot pour mot. Une leçon retouchée
 * dans le studio garde son texte. Ce que lisent les membres est identique (même texte une fois le passage développé).
 */
final class Version20261204200000 extends AbstractMigration
{
    private const PASSAGES = array (
  'c04-il-est-temps-de-mettre' => 'Il est temps de mettre des mots sur ta fonction. Voici la formule :',
  'c04-prends-un-couteau-pour-quoi' => 'Prends un couteau. Pour quoi est-il fait ? Pour couper.

Remarque une chose simple : le couteau ne coupe pas seulement à la fin de sa vie, comme l\'aboutissement d\'un grand projet. Il coupe **chaque fois qu\'il rencontre une matière**. Dans une cuisine modeste ou dans un grand restaurant, sur du pain ou sur une corde, sa fonction s\'exerce dès qu\'il est en contact avec quelque chose à trancher.',
  'c05-1-la-valeur-vecue-c' => '**1. La valeur vécue.** C\'est celle qui se manifeste dans tes choix répétés, semaine après semaine, même quand personne ne regarde. Elle ne se proclame pas : elle s\'observe dans ton agenda, tes dépenses, tes réactions sous pression.',
  'c05-les-valeurs-sont-les-principes' => 'Les valeurs sont les principes qui guident tes choix. Elles répondent à la question : *selon quels principes est-ce que je veux mener ma vie ?*',
  'c05-toutes-les-certitudes-ne-se' => 'Toutes les certitudes ne se valent pas. Imagine trois cercles concentriques : plus tu vas vers le centre, plus la conviction est profonde et déterminante.',
  'c05-un-exemple-simple-tu-declares' => 'Un exemple simple : tu déclares « La famille est ma priorité ». Mais ton agenda montre quatorze heures de travail par jour et un dimanche sur deux en réunion. Ta valeur vécue, cette saison, c\'est le travail. La reconnaître est la première étape de l\'alignement, pas une condamnation.',
  'c06-beaucoup-de-croyants-se-mefient' => 'Beaucoup de croyants se méfient de leurs passions. On leur a appris que ce qui est agréable est suspect, et que la volonté de Dieu est forcément pénible. Pourtant, le psalmiste relie le désir du cœur et la joie trouvée en Dieu. Quand Dieu est au centre, nos désirs ne sont plus des ennemis : ils deviennent des indices.',
  'c06-la-question-n-est-donc' => 'La question n\'est donc pas : « Ma passion est-elle assez noble ? » La question est : **« Comment Dieu veut-il que je l\'exerce au service des autres ? »**',
  'c07-le-piege-c-est-que' => 'Le piège, c\'est que tes dons te semblent faciles, tellement faciles que tu sous-estimes leur valeur. Tu penses : « Tout le monde peut faire ça. » Non. Ce qui est naturel pour toi est souvent une montagne pour les autres.',
  'c08-imagine-deux-personnes-avec-le' => 'Imagine deux personnes avec le même but : aider les gens à se transformer. L\'une est extravertie, spontanée, relationnelle : elle sera peut-être une coach énergique ou une prédicatrice enflammée. L\'autre est introvertie, analytique, profonde : elle sera peut-être auteure, conseillère ou formatrice spécialisée.

Le but est le même, mais il s\'exprime de manière radicalement différente selon la personnalité. Les deux expressions sont valables, et l\'Église a besoin des deux.',
  'c08-ta-personnalite-c-est-la' => 'Ta personnalité, c\'est la manière dont tu perçois le monde, dont tu prends tes décisions, dont tu entres en relation avec les autres et dont tu te recharges. Apprendre à la connaître relève de la sagesse, et non du narcissisme.',
  'c09-qualite-ce-que-cela-veut' => '| Qualité | Ce que cela veut dire |
| --- | --- |
| **Personnelle** | Rédigée à la première personne, elle parle de toi, pas de ce que les autres attendent |
| **Positive** | Tournée vers ce que tu veux bâtir, pas vers ce que tu fuis |
| **Précise** | Assez concrète pour être visualisée |
| **Passionnante** | Elle t\'émeut quand tu la lis à voix haute |
| **Possible avec Dieu** | Ambitieuse, mais ancrée dans la foi et non dans l\'orgueil |',
  'c09-remarque-l-ordre-le-fardeau' => 'Remarque l\'ordre : le fardeau, la prière, puis la vision. Une vision qui naît dans la prière a des racines plus profondes qu\'une vision née dans la comparaison.',
  'c09-voir-et-avoir-une-vision' => 'Voir et avoir une vision sont deux choses distinctes. Tout le monde voit : nos yeux perçoivent le présent. Mais avoir une vision, c\'est voir ce qui n\'existe pas encore. C\'est tenir dans son esprit une image de l\'avenir assez nette pour guider les décisions d\'aujourd\'hui.',
  'c13-beaucoup-pensent-que-la-croissance' => 'Beaucoup pensent que la croissance vient avec le temps et l\'expérience. C\'est une illusion. Le temps passe pour tout le monde ; tout le monde ne grandit pas. Certains ont vingt ans d\'expérience ; d\'autres ont répété vingt fois la même année.',
  'c13-samson-n-a-pas-echoue' => 'Samson n\'a pas échoué par manque de puissance. Il a échoué par manque d\'intentionnalité, et ce manque a un nom dans l\'Écriture : il a méprisé sa consécration. Sa force était immense ; son caractère n\'était pas assez solide pour la porter.',
  'c13-samson-ne-manquait-ni-de' => 'Samson ne manquait ni de but, ni de don. Il avait tout.',
  'c13-tes-principes-de-croissance-sont' => '**Tes principes de croissance** sont tes règles personnelles, celles qui gouvernent ta manière d\'apprendre et de progresser. Par exemple :

- « Je ne termine jamais une journée sans avoir appris une chose nouvelle. »
- « Le retour difficile est mon meilleur engrais. »
- « Je lis avant de faire défiler mon téléphone. »',
  'c14-direction-ce-que-c-est' => '| Direction | Ce que c\'est | Exemples |
| --- | --- | --- |
| **Développer** | Des traits que tu veux voir naître et croître | Persévérance, intégrité, humilité, gratitude, ponctualité |
| **Affermir** | Des traits déjà présents, mais fragiles sous pression | La confiance ancrée dans ton identité en Christ, la capacité à décider, la résilience, le discernement |
| **Abandonner** | Des traits qui te freinent activement | La procrastination, l\'indécision chronique, la victimisation, la comparaison, le besoin d\'approbation |

Un conseil : ne travaille pas dix traits à la fois. Choisis-en un par direction pour cette saison. Le caractère se bâtit comme un muscle, par la répétition, pas par la résolution.',
  'c14-le-caractere-c-est-qui' => 'Le caractère, c\'est qui tu es quand personne ne regarde. C\'est la cohérence entre ce que tu professes et ce que tu pratiques. C\'est la capacité à tenir tes engagements quand c\'est difficile, à dire la vérité quand c\'est coûteux, à rester debout quand tout invite à se coucher.',
  'c15-il-existe-un-mythe-tenace' => 'Il existe un mythe tenace dans notre culture de la performance : celui de l\'homme qui s\'est fait tout seul. Ce mythe est inspirant, parce qu\'il valorise la responsabilité personnelle. Il est aussi dangereux, parce qu\'il cache une vérité fondamentale : personne n\'a jamais accompli quelque chose de grand seul.',
  'c16-il-y-a-une-distinction' => 'Il y a une distinction importante. Tes dons et talents sont ce que Dieu a déposé en toi. Tes compétences sont ce que tu construis sur cette fondation. L\'un est une grâce reçue ; l\'autre est une responsabilité assumée.',
  'c16-pour-chaque-competence-la-methode' => 'Pour chaque compétence, la méthode KIINI propose trois stratégies :

- **Consolider** une base existante mais fragile. Par exemple : tu parles anglais, mais tu n\'oses pas en réunion.
- **Bâtir** une compétence nouvelle dont ta vision a besoin. Par exemple : apprendre la gestion de projet pour lancer ton initiative.
- **Faire levier** sur une expertise déjà forte, pour multiplier ton impact. Par exemple : transformer ton savoir-faire en formation pour les autres.',
  'c16-trois-competences-par-an-travaillees' => 'Trois compétences par an, travaillées sérieusement, valent mieux que quinze effleurées.',
  'c16-un-don-sans-competence-reste' => 'Un don sans compétence reste brut. Un don travaillé devient un instrument de précision.',
  'c16-une-competence-se-batit-avec' => 'Une compétence se bâtit avec des moyens concrets. Pour chacune, choisis tes ressources : un livre, une formation, un mentor, une pratique, un projet pilote. Rappelle-toi les trois familles du chapitre 13 : l\'immersion (recevoir un savoir), l\'imitation (apprendre d\'un modèle), l\'implication (apprendre en faisant). La plus négligée est souvent la troisième. On n\'apprend pas à nager en lisant un livre sur la natation.',
  'c17-apres-la-victoire-spectaculaire-du' => 'Après la victoire spectaculaire du mont Carmel, le prophète Élie s\'effondre dans le désert. Épuisé, découragé, il demande la mort, puis s\'endort sous un genêt (1 Rois 19:4-5).',
  'c17-dieu-prend-soin-du-corps' => 'Dieu prend soin du corps de son prophète avant de reprendre la conversation spirituelle. Le sommeil et la nourriture faisaient partie de sa réponse.',
  'c17-domaine-exemple-de-pratique-comment' => '| Domaine | Exemple de pratique | Comment je la mesure |
| --- | --- | --- |
| Sommeil | Me coucher avant 23 h en semaine | Nombre de soirs par semaine |
| Mouvement | Marcher 30 minutes, 5 jours par semaine | Minutes par semaine |
| Alimentation | Boire de l\'eau à chaque repas, limiter le sucre | Jours respectés |
| Émotions | Noter chaque soir ce que je ressens et pourquoi | Bilan du jour rempli |
| Spiritualité | 20 minutes de prière et de lecture chaque matin | Jours réalisés |
| Repos | Un jour par semaine sans travail ni écran professionnel | Semaines respectées |
| Écrans | Pas de téléphone pendant la première heure du jour | Jours respectés |',
  'c17-tu-peux-avoir-la-plus' => 'Tu peux avoir la plus belle vision du monde, les objectifs les plus précis, le réseau le plus solide, et tout voir s\'effondrer parce que tu as négligé l\'instrument avec lequel tu joues la partition de ta vie : ton corps, ton âme et ton esprit.',
  'c17-une-pratique-simple-change-beaucoup' => 'Une pratique simple change beaucoup de choses : le **bilan du jour**. Chaque soir, en deux minutes, tu notes :

1. **Mon intention** du jour : l\'ai-je tenue ?
2. **Mon énergie**, de 1 à 5.
3. **Mon humeur**, de 1 à 5.
4. **Mon niveau de stress**, de 1 à 5.
5. **Un sujet de gratitude.**

Au bout de quelques semaines, des tendances apparaissent. Tu découvres ce qui te vide et ce qui te recharge. Ce n\'est plus une impression, c\'est une observation.',
  'c18-au-dela-de-tes-dons' => 'Au-delà de tes dons, sept domaines de ta vie relèvent de ta gestion. Certains te paraîtront évidents, d\'autres moins.',
  'c18-gerer-ne-se-fait-pas' => 'Gérer ne se fait pas une fois pour toutes. C\'est un cycle, que tu reprendras à chaque saison :',
  'c18-le-proprietaire-se-demande-l' => '| Le propriétaire se demande | L\'intendant se demande |
| --- | --- |
| Qu\'est-ce que je possède ? | Qu\'est-ce qui m\'est confié ? |
| Comment en profiter ? | À quoi cela doit-il servir ? |
| Comment le protéger des autres ? | Comment le faire fructifier pour d\'autres ? |
| De quoi ai-je encore besoin ? | Est-ce que je gère bien ce que j\'ai déjà ? |

Le propriétaire vit dans l\'inquiétude de perdre. L\'intendant vit dans la paix de servir. Ce qu\'il gère ne définit pas sa valeur ; la manière dont il le gère dit sa fidélité.',
  'c19-ce-qui-est-temporaire-ce' => '| Ce qui est temporaire | Ce qui a une valeur éternelle |
| --- | --- |
| Les biens et le confort | La relation avec Dieu |
| Le statut et les titres | L\'obéissance et le caractère |
| La réputation humaine | L\'amour et le service |
| La réussite centrée sur soi | Les personnes et la vérité transmise |',
  'c19-imagine-une-corde-tres-longue' => 'Imagine une corde très longue. Elle traverse la pièce où tu te trouves, et continue bien au-delà de ce que tu peux voir. Sur les tout premiers centimètres, il y a une petite marque rouge. Ces quelques centimètres représentent ta vie présente. Le reste de la corde, c\'est l\'éternité.

Pose-toi alors la question : pourquoi consacrer autant d\'énergie aux premiers centimètres, et si peu à ce qui vient après ?',
  'c20-dimension-ce-que-c-est' => '| Dimension | Ce que c\'est | La question |
| --- | --- | --- |
| **L\'héritage des valeurs** | Ce que tes enfants, tes disciples, tes équipes auront appris de toi sur la manière de vivre | Qu\'ont-ils vu dans ma façon de traiter les autres, de croire, de persévérer ? |
| **L\'héritage des œuvres** | Les réalisations concrètes qui subsistent : un livre, une organisation, un programme, une maison | Qu\'est-ce que je bâtis qui servira encore après moi ? |
| **L\'héritage des personnes** | Ceux que tu as formés, encouragés, envoyés | Qui porte déjà mon influence dans des lieux que je n\'atteindrai jamais ? |',
  'c20-un-jour-tu-ne-seras' => 'Un jour, tu ne seras plus là. Cette réalité pose la question qui donne son sens à tout ce livre : **qu\'est-ce qui continuera de porter du fruit après toi ?**',
  'equation-du-but' => '> **À ce jour, je discerne que Dieu m\'a fait pour \\[ACTION\\] afin que \\[CHANGEMENT\\].**',
);

    public function getDescription(): string
    {
        return 'Leçons de l\'Académie : les passages recopiés du livre deviennent des renvois [[livre:cle]]';
    }

    public function up(Schema $schema): void
    {
        $this->rewrite(function (string $text): string {
            foreach (self::PASSAGES as $key => $passage) {
                $text = (string) preg_replace('/(?<=\A|\n\n)'.preg_quote($passage, '/').'(?=\n\n|\n?\z)/u', '[[livre:'.$key.']]', $text);
            }

            return $text;
        });
    }

    public function down(Schema $schema): void
    {
        $this->rewrite(fn (string $text): string => (string) preg_replace_callback('/^\[\[livre:([a-z0-9-]+)\]\]$/mu',
            fn (array $m): string => self::PASSAGES[$m[1]] ?? $m[0], $text));
    }

    /** @param callable(string): string $change */
    private function rewrite(callable $change): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, content_markdown FROM academy_lesson') as $row) {
            $text = (string) $row['content_markdown'];
            $new = $change($text);
            if ($new !== $text) {
                $this->addSql('UPDATE academy_lesson SET content_markdown = ? WHERE id = ? AND content_markdown = ?', [$new, $row['id'], $text]);
            }
        }
    }
}
