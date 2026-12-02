<?php

namespace App\Mobile\Controller;

use App\Bible\Entity\BibleHighlight;
use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BiblePractice;
use App\Bible\Service\BibleReference;
use App\Journal\Entity\ReflectionNote;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La Bible dans l'application mobile (02/12/2026, docs/modules/bible.md).
 * - Le texte : l'application télécharge une traduction entière (`fichier`, adresse publique /bible/hors-ligne/{t}.json)
 *   et la garde sur le téléphone : lecture et recherche sans réseau.
 * - Les notes et « Mettre en pratique » (lot 2) : mêmes règles que le site (BiblePractice).
 */
#[IsGranted('ROLE_USER')]
final class MobileBibleController extends AbstractController
{
    use MobileJsonTrait;

    public function __construct(private readonly BibleLibrary $bible, private readonly BiblePractice $practice)
    {
    }

    #[Route('/api/mobile/v1/bible', name: 'api_mobile_v1_bible', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $user = $this->currentMobileUser();
        $translations = [];
        foreach (BibleLibrary::TRANSLATIONS as $code => $t) {
            $version = $this->bible->offlineFile($code)['version'];
            $translations[] = ['code' => $code, 'nom' => $t[0], 'nomCourt' => $t[1], 'description' => $t[2], 'licence' => $t[3],
                'langue' => $t[4], 'version' => $version, 'fichier' => '/bible/hors-ligne/'.$code.'.json?v='.$version];
        }
        $books = [];
        foreach (BibleBooks::BOOKS as $code => $b) {
            $books[] = ['code' => $code, 'adresse' => $b[0], 'nom' => $b[1], 'testament' => $b[2],
                'unChapitre' => \in_array($code, BibleBooks::SINGLE_CHAPTER, true)];
        }
        $aliases = [];
        foreach (BibleBooks::BOOKS as $code => $b) {
            foreach ([$b[1], $b[0], ...$b[3]] as $alias) {
                $aliases[BibleBooks::fold($alias)] = $code;
            }
        }
        $goals = $this->practice->goals($user);

        return $this->jsonNoStore([
            'traductions' => $translations,
            'parDefaut' => BibleLibrary::DEFAULT,
            'livres' => $books,
            'abreviations' => $aliases,
            'couleurs' => array_map(fn ($k, $c) => ['cle' => $k, 'libelle' => $c[0], 'fond' => $c[1]], array_keys(BibleHighlight::COLORS), BibleHighlight::COLORS),
            'typesDeNote' => array_map(fn ($v, $l) => ['cle' => $v, 'libelle' => $l], array_keys(BiblePractice::NOTE_TYPES), BiblePractice::NOTE_TYPES),
            'misesEnPratique' => array_map(fn ($v, $l) => ['cle' => $v, 'libelle' => $l], array_keys(BiblePractice::KINDS), BiblePractice::KINDS),
            'objectifs' => [
                'croissance' => self::options($goals['growth']),
                'vie' => self::options($goals['life']),
            ],
        ]);
    }

    /** Notes et mises en pratique de la personne sur un chapitre. */
    #[Route('/api/mobile/v1/bible/{livre}/{chapitre}', name: 'api_mobile_v1_bible_chapter', requirements: ['livre' => '[0-9A-Z]{1,3}', 'chapitre' => '\d{1,3}'], methods: ['GET'])]
    public function chapter(string $livre, int $chapitre): JsonResponse
    {
        $user = $this->currentMobileUser();
        if (!isset(BibleBooks::BOOKS[$livre]) || !$this->bible->chapter(BibleLibrary::DEFAULT, $livre, $chapitre)) {
            return $this->jsonError('Chapitre introuvable.', Response::HTTP_NOT_FOUND, 'CHAPTER_NOT_FOUND');
        }
        $mine = $this->practice->forChapter($user, $livre, $chapitre);

        return $this->jsonNoStore([
            'notes' => array_map(self::serializeNote(...), $mine['notes']),
            'misesEnPratique' => array_map(fn (array $p) => ['type' => $p['kind'], 'titre' => $p['title'], 'passage' => $p['ref']->key(), 'libelle' => $p['ref']->label()], $mine['practices']),
            'versetsCommentes' => array_keys($mine['verses']),
            'notesParVerset' => (object) $mine['notesByVerse'],
            'surlignages' => (object) $mine['highlights'],
        ]);
    }

    /** Surligner (couleur) ou effacer (couleur vide) les versets d'un passage. */
    #[Route('/api/mobile/v1/bible/surligner', name: 'api_mobile_v1_bible_highlight', methods: ['POST'])]
    public function highlight(Request $request): JsonResponse
    {
        $user = $this->currentMobileUser();
        $data = $this->decodeJson($request) ?? [];
        $ref = BibleReference::fromKey(\is_string($data['passage'] ?? null) ? $data['passage'] : null);
        if (!$ref || !$this->bible->chapter(BibleLibrary::DEFAULT, $ref->book, $ref->chapter)) {
            return $this->jsonError('Passage introuvable.', Response::HTTP_BAD_REQUEST, 'INVALID_PASSAGE');
        }
        try {
            $this->practice->highlight($user, $ref, \is_string($data['couleur'] ?? null) ? $data['couleur'] : '');
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'INVALID_HIGHLIGHT');
        }

        return $this->jsonNoStore(['surlignages' => (object) $this->practice->forChapter($user, $ref->book, $ref->chapter)['highlights']]);
    }

    #[Route('/api/mobile/v1/bible/notes/{id}', name: 'api_mobile_v1_bible_note_update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function updateNote(int $id, Request $request): JsonResponse
    {
        $user = $this->currentMobileUser();
        $data = $this->decodeJson($request) ?? [];
        $content = \is_string($data['contenu'] ?? null) ? trim($data['contenu']) : '';
        if ('' === $content || mb_strlen($content) > 20000) {
            return $this->jsonError('Le texte de la note ne peut pas être vide.', Response::HTTP_BAD_REQUEST, 'EMPTY_NOTE');
        }
        $note = $this->practice->updateNote($user, $id, \is_string($data['titre'] ?? null) ? $data['titre'] : null, $content, \is_string($data['type'] ?? null) ? $data['type'] : '');
        if (!$note) {
            return $this->jsonError('Note introuvable.', Response::HTTP_NOT_FOUND, 'NOTE_NOT_FOUND');
        }

        return $this->jsonNoStore(['note' => self::serializeNote($note)]);
    }

    #[Route('/api/mobile/v1/bible/notes/{id}', name: 'api_mobile_v1_bible_note_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteNote(int $id): JsonResponse
    {
        $user = $this->currentMobileUser();
        if (!$this->practice->deleteNote($user, $id)) {
            return $this->jsonError('Note introuvable.', Response::HTTP_NOT_FOUND, 'NOTE_NOT_FOUND');
        }

        return $this->jsonNoStore(['ok' => true]);
    }

    /** Tous mes surlignages et notes, dans l'ordre de la Bible (filtres : livre, couleur, type). */
    #[Route('/api/mobile/v1/bible/mes-passages', name: 'api_mobile_v1_bible_overview', methods: ['GET'])]
    public function overview(Request $request): JsonResponse
    {
        $user = $this->currentMobileUser();
        $q = $request->query;
        $book = isset(BibleBooks::BOOKS[$q->getString('livre')]) ? $q->getString('livre') : null;
        $color = isset(BibleHighlight::COLORS[$q->getString('couleur')]) ? $q->getString('couleur') : null;
        $type = isset(BiblePractice::NOTE_TYPES[$q->getString('type')]) ? $q->getString('type') : null;
        $groups = [];
        foreach ($this->practice->overview($user, $book, $color, $type) as $g) {
            $groups[] = [
                'livre' => $g['book'], 'chapitre' => $g['chapter'], 'libelle' => BibleBooks::chapterLabel($g['book'], $g['chapter']),
                'surlignages' => array_map(fn (array $h) => ['passage' => $h['ref']->key(), 'libelle' => $h['ref']->label(), 'couleur' => $h['color'],
                    'texte' => implode(' ', $this->bible->passage($h['ref']))], $g['highlights']),
                'notes' => array_map(self::serializeNote(...), $g['notes']),
            ];
        }

        return $this->jsonNoStore(['groupes' => $groups]);
    }

    #[Route('/api/mobile/v1/bible/notes', name: 'api_mobile_v1_bible_note', methods: ['POST'])]
    public function addNote(Request $request): JsonResponse
    {
        $user = $this->currentMobileUser();
        $data = $this->decodeJson($request) ?? [];
        $ref = BibleReference::fromKey(\is_string($data['passage'] ?? null) ? $data['passage'] : null);
        if (!$ref || !$this->bible->chapter(BibleLibrary::DEFAULT, $ref->book, $ref->chapter)) {
            return $this->jsonError('Passage introuvable.', Response::HTTP_BAD_REQUEST, 'INVALID_PASSAGE');
        }
        $content = \is_string($data['contenu'] ?? null) ? trim($data['contenu']) : '';
        if ('' === $content || mb_strlen($content) > 20000) {
            return $this->jsonError('Écrivez votre note avant de l\'enregistrer.', Response::HTTP_BAD_REQUEST, 'EMPTY_NOTE');
        }
        $note = $this->practice->addNote($user, $ref, $content, \is_string($data['type'] ?? null) ? $data['type'] : 'REFLECTION', \is_string($data['titre'] ?? null) ? $data['titre'] : null);

        return $this->jsonNoStore(['note' => self::serializeNote($note)], Response::HTTP_CREATED);
    }

    #[Route('/api/mobile/v1/bible/pratique', name: 'api_mobile_v1_bible_practice', methods: ['POST'])]
    public function addPractice(Request $request): JsonResponse
    {
        $user = $this->currentMobileUser();
        $data = $this->decodeJson($request) ?? [];
        $ref = BibleReference::fromKey(\is_string($data['passage'] ?? null) ? $data['passage'] : null);
        if (!$ref || !$this->bible->chapter(BibleLibrary::DEFAULT, $ref->book, $ref->chapter)) {
            return $this->jsonError('Passage introuvable.', Response::HTTP_BAD_REQUEST, 'INVALID_PASSAGE');
        }
        $str = fn (string $k) => \is_string($data[$k] ?? null) ? $data[$k] : '';
        try {
            $this->practice->practice($user, $ref, $str('type'), $str('titre'), ['goal' => $str('objectif'), 'frequency' => $str('frequence'), 'date' => $str('date')]);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_BAD_REQUEST, 'INVALID_PRACTICE');
        }

        return $this->jsonNoStore(['ok' => true, 'passage' => $ref->key(), 'libelle' => $ref->label()], Response::HTTP_CREATED);
    }

    /** @return array<string, mixed> */
    private static function serializeNote(ReflectionNote $n): array
    {
        $ref = BibleReference::fromKey($n->getBibleRef());

        return ['id' => $n->getId(), 'passage' => $ref?->key(), 'libelle' => $ref?->label(), 'debut' => $ref?->verseStart, 'fin' => $ref ? ($ref->verseEnd ?? $ref->verseStart) : null,
            'titre' => $n->getTitle(), 'type' => $n->getType()->value,
            'typeLibelle' => $n->getType()->label(), 'contenu' => $n->getContent(), 'date' => $n->getDate()->format(\DATE_ATOM)];
    }

    /**
     * @param array<string, string> $goals
     *
     * @return list<array{valeur: string, titre: string}>
     */
    private static function options(array $goals): array
    {
        return array_map(fn ($v, $t) => ['valeur' => $v, 'titre' => $t], array_keys($goals), $goals);
    }
}
