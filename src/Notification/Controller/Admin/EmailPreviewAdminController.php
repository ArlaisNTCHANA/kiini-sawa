<?php

namespace App\Notification\Controller\Admin;

use App\Compte\Entity\User;
use App\Notification\Entity\EmailAutomation;
use App\Notification\Entity\EmailSetting;
use App\Notification\Service\AutomationSender;
use App\Notification\Service\EmailCatalog;
use App\Notification\Service\EmailRules;
use App\Notification\Service\EmailSettings;
use App\Notification\Service\EmailText;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin › Réglages › Les e-mails (aperçu le 27/11/2026, centre de réglage le 28/11/2026).
 *
 * Tous les e-mails de l'application : quand ils partent, combien sont partis, et pour chacun : le couper (sauf ceux qui
 * sont indispensables), réécrire son objet et son texte (brouillon, essai, publication, retour au texte d'origine),
 * régler ses délais. Plus les e-mails automatiques créés par l'administrateur (déclencheur, public, texte) et la limite
 * d'e-mails automatiques par jour et par membre. Chaque action réussie est notée au journal des administrateurs.
 */
#[Route('/admin/emails', name: 'admin_emails')]
#[IsGranted('ROLE_ADMIN')]
class EmailPreviewAdminController extends AbstractController
{
    private const CSRF = 'admin_emails';

    public function __construct(
        private readonly EmailCatalog $catalog,
        private readonly EmailSettings $settings,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly AutomationSender $automations,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(): Response
    {
        $all = $this->catalog->all();
        $rows = [];
        foreach ($all as $key => $email) {
            $setting = $this->settings->get($key);
            $rows[$key] = $email + [
                'whenNow' => EmailRules::when($key, $this->settings->params($key), $email['when']),
                'locked' => EmailRules::get($key)['locked'] ?? null,
                'enabled' => $this->settings->isEnabled($key),
                'rewritten' => (bool) $setting?->isRewritten(),
                'draft' => (bool) $setting?->hasDraft(),
            ];
        }

        return $this->render('notification/admin/emails_index.html.twig', [
            'rows' => $rows, 'groups' => EmailCatalog::GROUPS, 'stats' => $this->stats(),
            'automations' => $this->em->getRepository(EmailAutomation::class)->findBy([], ['id' => 'DESC']),
            'cap' => $this->settings->dailyCap(), 'since' => $this->countingSince(),
        ]);
    }

    #[Route('/reglages', name: '_settings', methods: ['POST'], priority: 10)]
    public function saveSettings(Request $request): Response
    {
        if ($this->badToken($request)) {
            return $this->redirectToRoute('admin_emails');
        }
        $cap = max(0, min(5, $request->request->getInt('limite')));
        $this->settings->forEdit(EmailSetting::GLOBAL)->setParams(['limite' => $cap])->setUpdatedBy($this->me());
        $this->em->flush();
        $this->addFlash('success', 0 === $cap ? 'Plus de limite d\'e-mails automatiques par jour.' : 'Au plus '.$cap.' e-mail'.($cap > 1 ? 's' : '').' automatique'.($cap > 1 ? 's' : '').' par jour et par membre.');

        return $this->redirectToRoute('admin_emails');
    }

    // ── Un e-mail de l'application ────────────────────────────────────────────────────────────────────────────────

    #[Route('/{key}', name: '_show', requirements: ['key' => '[a-z0-9_]+'], methods: ['GET'])]
    public function show(string $key, Request $request): Response
    {
        $all = $this->catalog->all();
        if (!isset($all[$key])) {
            return $this->redirectToRoute('admin_emails');
        }
        $email = $all[$key];
        $rules = EmailRules::get($key);
        $setting = $this->settings->get($key);
        $version = 'brouillon' === $request->query->get('version') && $setting?->hasDraft() ? 'brouillon' : 'en_ligne';
        $preview = 'brouillon' === $version
            ? $this->render_($key, $email, $setting?->getDraftSubject(), $setting?->getDraftBody(), $setting?->getDraftButton())
            : $this->render_($key, $email, $setting?->getSubject(), $setting?->getBody(), $setting?->getButton());

        // Texte à modifier : le brouillon, sinon la version en ligne, sinon le texte d'origine traduit
        $editor = null;
        if ($rules['editable'] ?? false) {
            $original = EmailText::fromHtml($key, $this->renderView($email['template'], $email['context']), $email['context']);
            $editor = [
                'subject' => $setting?->getDraftSubject() ?? $setting?->getSubject() ?? EmailText::toFields($key, $email['subject'], $email['context']),
                'body' => $setting?->getDraftBody() ?? $setting?->getBody() ?? $original['body'],
                'button' => $setting?->getDraftButton() ?? $setting?->getButton() ?? $original['button'] ?? '',
                'fields' => array_keys(EmailText::fields($key)),
                'required' => $rules['required'] ?? [],
                'hasButton' => isset($rules['button']),
            ];
            // Texte refusé à l'enregistrement : rendu tel que saisi, pour le corriger sans le retaper
            $kept = $request->getSession()->remove('email_texte_'.$key);
            if (\is_array($kept)) {
                $editor = array_replace($editor, array_intersect_key($kept, ['subject' => 1, 'body' => 1, 'button' => 1]));
            }
        }
        $params = [];
        if (!isset($rules['sameAs'])) {
            foreach ($rules['params'] ?? [] as $name => [$label, $default, $min, $max]) {
                $params[$name] = ['label' => $label, 'value' => $this->settings->param($key, $name), 'default' => $default, 'min' => $min, 'max' => $max];
            }
        }
        $stats = $this->stats()[$key] ?? ['week' => 0, 'month' => 0];

        return $this->render('notification/admin/emails.html.twig', [
            'all' => $all, 'groups' => EmailCatalog::GROUPS, 'key' => $key, 'email' => $email, 'rules' => $rules, 'setting' => $setting,
            'enabled' => $this->settings->isEnabled($key), 'whenNow' => EmailRules::when($key, $this->settings->params($key), $email['when']),
            'html' => $preview['html'], 'subject' => $preview['subject'], 'version' => $version, 'editor' => $editor, 'params' => $params,
            'stats' => $stats, 'since' => $this->countingSince(),
        ]);
    }

    #[Route('/{key}/activer', name: '_toggle', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function toggle(string $key, Request $request): Response
    {
        if ($this->badToken($request) || !isset($this->catalog->all()[$key])) {
            return $this->redirectToRoute('admin_emails');
        }
        if (EmailRules::isLocked($key)) {
            $this->addFlash('error', 'Cet e-mail est toujours envoyé : il ne peut pas être coupé.');

            return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
        }
        $on = '1' === $request->request->get('enabled');
        $this->settings->forEdit($key)->setEnabled($on)->setUpdatedBy($this->me());
        $this->em->flush();
        $label = $this->catalog->all()[$key]['label'];
        $this->addFlash('success', $on ? '« '.$label.' » est de nouveau envoyé.' : '« '.$label.' » ne part plus. Vous pouvez le réactiver à tout moment.');

        return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
    }

    #[Route('/{key}/delais', name: '_params', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function params(string $key, Request $request): Response
    {
        $defs = EmailRules::get($key)['params'] ?? [];
        if ($this->badToken($request) || [] === $defs) {
            return $this->redirectToRoute('admin_emails');
        }
        $values = [];
        foreach ($defs as $name => [$label, $default, $min, $max]) {
            $v = $request->request->getInt($name, $default);
            if ($v < $min || $v > $max) {
                $this->addFlash('error', $label.' : entre '.$min.' et '.$max.'.');

                return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
            }
            if ($v !== $default) {
                $values[$name] = $v;
            }
        }
        $this->settings->forEdit($key)->setParams($values)->setUpdatedBy($this->me());
        $this->em->flush();
        $this->settings->reset();
        $this->addFlash('success', 'Délai enregistré : '.EmailRules::when($key, $this->settings->params($key), ''));

        return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
    }

    #[Route('/{key}/texte', name: '_text', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function text(string $key, Request $request): Response
    {
        if ($this->badToken($request) || !(EmailRules::get($key)['editable'] ?? false) || !isset($this->catalog->all()[$key])) {
            return $this->redirectToRoute('admin_emails');
        }
        $subject = trim($request->request->getString('subject'));
        $body = trim($request->request->getString('body'));
        $button = trim($request->request->getString('button'));
        $problems = EmailText::problems($key, $subject, $body);
        if (mb_strlen($subject) > 255 || mb_strlen($button) > 80) {
            $problems[] = 'Objet (255 caractères) ou bouton (80 caractères) trop long.';
        }
        $setting = $this->settings->forEdit($key);
        if ([] !== $problems) {
            // Le texte saisi n'est pas perdu : gardé en brouillon seulement s'il est valable ; sinon affiché à nouveau
            foreach ($problems as $p) {
                $this->addFlash('error', $p);
            }
            $request->getSession()->set('email_texte_'.$key, compact('subject', 'body', 'button'));

            return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
        }
        $setting->setDraft($subject, $body, '' === $button ? null : $button)->setUpdatedBy($this->me());
        $publish = 'publier' === $request->request->get('action');
        if ($publish) {
            $setting->publish();
        }
        $this->em->flush();
        $this->addFlash('success', $publish ? 'Nouveau texte en ligne : les prochains e-mails partiront avec lui.' : 'Brouillon enregistré. Relisez l\'aperçu, envoyez-vous un essai, puis publiez.');

        return $this->redirectToRoute('admin_emails_show', ['key' => $key, 'version' => $publish ? null : 'brouillon']);
    }

    #[Route('/{key}/publier', name: '_publish', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function publish(string $key, Request $request): Response
    {
        $setting = $this->settings->get($key);
        if ($this->badToken($request) || null === $setting || !$setting->hasDraft()) {
            return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
        }
        $setting = $this->settings->forEdit($key);
        $setting->publish()->setUpdatedBy($this->me());
        $this->em->flush();
        $this->addFlash('success', 'Nouveau texte en ligne : les prochains e-mails partiront avec lui.');

        return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
    }

    #[Route('/{key}/origine', name: '_revert', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function revert(string $key, Request $request): Response
    {
        if ($this->badToken($request) || null === $this->settings->get($key)) {
            return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
        }
        $this->settings->forEdit($key)->revert()->setUpdatedBy($this->me());
        $this->em->flush();
        $this->addFlash('success', 'Texte d\'origine rétabli (brouillon effacé).');

        return $this->redirectToRoute('admin_emails_show', ['key' => $key]);
    }

    #[Route('/{key}/essai', name: '_test', requirements: ['key' => '[a-z0-9_]+'], methods: ['POST'])]
    public function test(string $key, Request $request, MailerInterface $mailer, #[Autowire('%app.mailer_from%')] string $from): Response
    {
        $all = $this->catalog->all();
        $me = $this->getUser();
        if (!isset($all[$key]) || !$me instanceof User || $this->badToken($request)) {
            return $this->redirectToRoute('admin_emails');
        }
        $setting = $this->settings->get($key);
        $draft = 'brouillon' === $request->request->get('version') && $setting?->hasDraft();
        $email = $all[$key];
        $mail = (new TemplatedEmail())->from(Address::create($from))->to((string) $me->getEmail())
            ->subject($email['subject'])->htmlTemplate($email['template'])->context($email['context']);
        if (EmailRules::get($key)['editable'] ?? false) {
            $draft ? EmailText::apply($mail, $key, $setting?->getDraftSubject(), $setting?->getDraftBody(), $setting?->getDraftButton())
                : EmailText::apply($mail, $key, $setting?->getSubject(), $setting?->getBody(), $setting?->getButton());
        }
        $mail->subject('[Essai] '.$mail->getSubject());
        $mail->getHeaders()->addTextHeader('X-KS-Essai', '1');
        $mailer->send($mail);
        $this->addFlash('success', 'Envoyé à '.$me->getEmail().($draft ? ' (brouillon)' : '').' : regardez-le dans votre boîte (et sur votre téléphone).');

        return $this->redirectToRoute('admin_emails_show', ['key' => $key, 'version' => $draft ? 'brouillon' : null]);
    }

    /** Envois récents (04/12/2026, demande du fondateur : « voir ce qui part à qui ») : les 100 derniers, tous e-mails confondus. */
    #[Route('/envois', name: '_sends', methods: ['GET'], priority: 10)]
    public function sends(): Response
    {
        return $this->render('notification/admin/sends.html.twig', ['sends' => $this->recentSends(null, 100), 'since' => $this->countingSince()]);
    }

    // ── E-mails automatiques ──────────────────────────────────────────────────────────────────────────────────────

    #[Route('/automatiques/nouveau', name: '_auto_new', methods: ['GET', 'POST'], priority: 10)]
    public function newAutomation(Request $request): Response
    {
        $a = (new EmailAutomation())->setName('')->setSubject('Bonjour {prénom}')->setBody("Bonjour {prénom},\n\n\n\nDonnez du poids à ce qui compte vraiment,\n**L'équipe KIINI SAWA**")
            ->setButton('Ouvrir KIINI SAWA')->setButtonPath('/dashboard');

        return $this->automationForm($a, $request);
    }

    #[Route('/automatiques/{id}', name: '_auto', requirements: ['id' => '\d+'], methods: ['GET', 'POST'], priority: 10)]
    public function automation(EmailAutomation $a, Request $request): Response
    {
        return $this->automationForm($a, $request);
    }

    #[Route('/automatiques/{id}/activer', name: '_auto_toggle', requirements: ['id' => '\d+'], methods: ['POST'], priority: 10)]
    public function toggleAutomation(EmailAutomation $a, Request $request): Response
    {
        if (!$this->badToken($request)) {
            $on = '1' === $request->request->get('enabled');
            $a->setEnabled($on);
            $this->em->flush();
            $this->addFlash('success', $on ? '« '.$a->getName().' » est activé : il part à partir d\'aujourd\'hui, avec la tournée du matin.' : '« '.$a->getName().' » est en pause : il ne part plus.');
        }

        return $this->redirectToRoute('admin_emails_auto', ['id' => $a->getId()]);
    }

    #[Route('/automatiques/{id}/essai', name: '_auto_test', requirements: ['id' => '\d+'], methods: ['POST'], priority: 10)]
    public function testAutomation(EmailAutomation $a, Request $request, MailerInterface $mailer, #[Autowire('%app.mailer_from%')] string $from, #[Autowire('%app.founder_from%')] string $founderFrom): Response
    {
        $me = $this->getUser();
        if (!$this->badToken($request) && $me instanceof User) {
            $context = $this->automations->context($a, $me);
            // L'essai part comme la vraie lettre : une lettre d'Arlais vient de « Arlais NTCHANA <contact@…> » (04/12/2026)
            $mail = (new TemplatedEmail())->from(Address::create($a->isFounderLetter() ? $founderFrom : $from))->to((string) $me->getEmail())
                ->subject('[Essai] '.EmailText::subject($a->getKey(), $a->getSubject(), $context))
                ->htmlTemplate(EmailText::TEMPLATE)->context($this->automations->templateContext($a, $context) + ['unsubscribeUrl' => null]);
            $mail->getHeaders()->addTextHeader('X-KS-Essai', '1');
            $mailer->send($mail);
            $this->addFlash('success', 'Envoyé à '.$me->getEmail().' : regardez-le dans votre boîte.');
        }

        return $this->redirectToRoute('admin_emails_auto', ['id' => $a->getId()]);
    }

    #[Route('/automatiques/{id}/supprimer', name: '_auto_delete', requirements: ['id' => '\d+'], methods: ['POST'], priority: 10)]
    public function deleteAutomation(EmailAutomation $a, Request $request): Response
    {
        if ($this->badToken($request)) {
            return $this->redirectToRoute('admin_emails_auto', ['id' => $a->getId()]);
        }
        $name = $a->getName();
        $this->em->remove($a);
        $this->em->flush();
        $this->addFlash('success', 'E-mail automatique « '.$name.' » supprimé. Ceux qui l\'ont déjà reçu le gardent dans leur boîte.');

        return $this->redirectToRoute('admin_emails');
    }

    private function automationForm(EmailAutomation $a, Request $request): Response
    {
        $errors = [];
        if ($request->isMethod('POST')) {
            if ($this->badToken($request)) {
                return $this->redirectToRoute('admin_emails');
            }
            $r = $request->request;
            $a->setName(trim($r->getString('name')))->setTrigger($r->getString('trigger'))->setDays($r->getInt('days'))
                ->setAudience($r->getString('audience'))->setSender($r->getString('sender'))->setSubject(trim($r->getString('subject')))->setBody(trim($r->getString('body')))
                ->setButton('' === trim($r->getString('button')) ? null : trim($r->getString('button')))
                ->setButtonPath('' === trim($r->getString('buttonPath')) ? null : trim($r->getString('buttonPath')));
            $errors = $this->automationProblems($a);
            if ([] === $errors) {
                $new = null === $a->getId();
                $this->em->persist($a);
                $this->em->flush();
                $this->addFlash('success', $new ? 'E-mail automatique créé, en pause. Relisez-le, envoyez-vous un essai, puis activez-le.' : 'E-mail automatique enregistré.');

                return $this->redirectToRoute('admin_emails_auto', ['id' => $a->getId()]);
            }
        }
        $me = $this->getUser();
        $context = $me instanceof User ? $this->automations->context($a, $me) : ['name' => 'Esther', 'actionUrl' => '/'];
        $html = '' !== trim($a->getBody()) ? $this->renderView(EmailText::TEMPLATE, $this->automations->templateContext($a, $context) + ['unsubscribeUrl' => '#']) : '';

        return $this->render('notification/admin/automation.html.twig', [
            'a' => $a, 'errors' => $errors, 'html' => $html, 'subject' => EmailText::subject($a->getKey(), $a->getSubject(), $context),
            'triggers' => EmailAutomation::TRIGGERS, 'audiences' => EmailAutomation::AUDIENCES, 'senders' => EmailAutomation::SENDERS,
            'preview' => null !== $a->getId() ? $this->automations->preview($a, new \DateTimeImmutable('today')) : null,
            'sent' => null !== $a->getId() ? $this->stats()[$a->getKey()] ?? ['week' => 0, 'month' => 0] : null,
            'sends' => null !== $a->getId() ? $this->recentSends($a->getKey(), 20) : [],
            'isDraft' => AutomationSender::isDraft($a),
            'fields' => array_keys(EmailText::fields('auto_0')),
        ]);
    }

    /** @return list<string> */
    private function automationProblems(EmailAutomation $a): array
    {
        $errors = EmailText::problems('auto_0', $a->getSubject(), $a->getBody());
        if ('' === $a->getName() || mb_strlen($a->getName()) > 120) {
            $errors[] = 'Donnez-lui un nom (120 caractères au plus), pour le retrouver dans la liste.';
        }
        if (!isset(EmailAutomation::TRIGGERS[$a->getTrigger()])) {
            $errors[] = 'Choisissez un déclencheur.';
        }
        if ($a->getDays() < 0 || $a->getDays() > 365) {
            $errors[] = 'Nombre de jours : entre 0 et 365.';
        }
        if ('INACTIVE' === $a->getTrigger() && $a->getDays() < 7) {
            $errors[] = '« Jours sans visite » : 7 jours au moins.';
        }
        if (!isset(EmailAutomation::AUDIENCES[$a->getAudience()])) {
            $errors[] = 'Choisissez le public.';
        }
        if (mb_strlen($a->getSubject()) > 255 || mb_strlen((string) $a->getButton()) > 80) {
            $errors[] = 'Objet (255 caractères) ou bouton (80 caractères) trop long.';
        }
        $path = $a->getButtonPath();
        if (null !== $path && (!str_starts_with($path, '/') || str_starts_with($path, '//') || mb_strlen($path) > 255 || preg_match('/\s/', $path))) {
            $errors[] = 'Adresse du bouton : une page du site, qui commence par « / » (par exemple /academie).';
        }

        return $errors;
    }

    // ── Outils ────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array{subject: string, html: string} */
    private function render_(string $key, array $email, ?string $subject, ?string $body, ?string $button): array
    {
        $mail = (new TemplatedEmail())->subject($email['subject'])->htmlTemplate($email['template'])->context($email['context']);
        if ((EmailRules::get($key)['editable'] ?? false) && (null !== $subject || null !== $body)) {
            EmailText::apply($mail, $key, $subject, $body, $button);
        }

        return ['subject' => (string) $mail->getSubject(), 'html' => $this->renderView((string) $mail->getHtmlTemplate(), $mail->getContext())];
    }

    /**
     * Derniers envois (table email_send, gardée 90 jours) : date, e-mail, destinataire et sa fiche s'il a un compte.
     *
     * @return list<array{at: string, label: string, recipient: string, userId: ?int, name: ?string}>
     */
    private function recentSends(?string $key, int $limit): array
    {
        try {
            $rows = $this->db->fetchAllAssociative(
                'SELECT s.sent_at, s.email_key, s.recipient, u.id AS uid, p.first_name FROM email_send s LEFT JOIN `user` u ON u.email = s.recipient LEFT JOIN user_profile p ON p.user_id = u.id'
                .(null !== $key ? ' WHERE s.email_key = :k' : '').' ORDER BY s.sent_at DESC, s.id DESC LIMIT '.max(1, $limit),
                null !== $key ? ['k' => $key] : [],
            );
        } catch (\Throwable) {
            return [];
        }
        $labels = array_map(fn (array $e) => $e['label'], $this->catalog->all());
        foreach ($this->em->getRepository(EmailAutomation::class)->findAll() as $a) {
            $labels[$a->getKey()] = $a->getName();
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['at' => (string) $r['sent_at'], 'label' => $labels[$r['email_key']] ?? (string) $r['email_key'], 'recipient' => (string) $r['recipient'],
                'userId' => null !== $r['uid'] ? (int) $r['uid'] : null, 'name' => null !== $r['first_name'] && '' !== $r['first_name'] ? (string) $r['first_name'] : null];
        }

        return $out;
    }

    /** @return array<string, array{week: int, month: int}> envois par e-mail, 7 et 30 derniers jours */
    private function stats(): array
    {
        try {
            $rows = $this->db->fetchAllAssociative('SELECT email_key k, SUM(sent_at >= ?) w, COUNT(*) m FROM email_send WHERE sent_at >= ? GROUP BY email_key',
                [(new \DateTimeImmutable('-7 days'))->format('Y-m-d H:i:s'), (new \DateTimeImmutable('-30 days'))->format('Y-m-d H:i:s')]);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['k']] = ['week' => (int) $r['w'], 'month' => (int) $r['m']];
        }

        return $out;
    }

    private function countingSince(): ?string
    {
        try {
            $first = $this->db->fetchOne('SELECT MIN(sent_at) FROM email_send');
        } catch (\Throwable) {
            return null;
        }

        return $first ? (new \DateTimeImmutable((string) $first))->format('d/m/Y') : null;
    }

    private function badToken(Request $request): bool
    {
        return !$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'));
    }

    private function me(): ?string
    {
        $me = $this->getUser();

        return $me instanceof User ? $me->getEmail() : null;
    }
}
