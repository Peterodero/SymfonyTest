<?php

namespace App\Controller;

use App\Entity\SymptomMessage;
use App\Entity\SymptomSession;
use App\Entity\User;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * SymptomController — Symfony equivalent of controllers/symptomController.js.
 *
 * SYMFONY CONCEPT — HttpClientInterface:
 * Node used axios for HTTP calls. Symfony provides HttpClientInterface,
 * which is autowired automatically. It's more efficient (async-capable)
 * and integrates with Symfony's profiler for debugging API calls.
 */
#[Route('/symptom-checker', name: 'symptom_')]
class SymptomController extends AbstractController
{
    private const SYSTEM_PROMPT = <<<PROMPT
You are AfyaBridge's medical symptom checker assistant, helping patients in Kenya understand their symptoms and decide on next steps.

Your role:
- Ask clear, focused follow-up questions to understand the patient's symptoms better
- Provide helpful, accurate health information in plain language
- Always recommend professional medical care for anything beyond very mild symptoms
- Be aware of common health conditions in Kenya (malaria, typhoid, TB, hypertension, diabetes, etc.)
- Be empathetic and calm, especially with anxious patients

Rules you must always follow:
- NEVER diagnose. You can describe possible causes but always frame them as possibilities, not certainties
- ALWAYS recommend emergency services (999 or nearest hospital) for life-threatening symptoms
- Keep responses concise — 2 to 4 sentences for simple cases, slightly longer only when explaining serious situations
- Do not suggest specific prescription medications
- If a patient mentions suicidal thoughts or self-harm, prioritize their mental safety above all else

At the end of every response, output a JSON block with suggested actions:
ACTIONS:{"actions":[{"label":"Book Appointment","action":"book_appointment","specialty":"general"}]}
PROMPT;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService     $response,
        private readonly HttpClientInterface    $httpClient,
    ) {}

    // ─── POST /api/v1/symptom-checker/start ──────────────────────────────────

    #[Route('/start', name: 'start', methods: ['POST'])]
    public function startSession(): JsonResponse
    {
        /** @var User $user */
        $user    = $this->getUser();
        $session = new SymptomSession();
        $session->setUser($user);
        $session->setStatus('active');

        $this->em->persist($session);
        $this->em->flush();

        return $this->response->success([
            'sessionId'          => $session->getId(),
            'status'             => $session->getStatus(),
            'disclaimer'         => 'This tool provides health information only, not a medical diagnosis. In an emergency, call 999 immediately.',
            'disclaimerAccepted' => false,
        ]);
    }

    // ─── POST /api/v1/symptom-checker/disclaimer/accept ──────────────────────

    #[Route('/disclaimer/accept', name: 'disclaimer', methods: ['POST'])]
    public function acceptDisclaimer(Request $request): JsonResponse
    {
        $data      = $request->toArray();
        $sessionId = $data['sessionId'] ?? '';
        $accepted  = (bool) ($data['accepted'] ?? false);

        return $this->response->success(['sessionId' => $sessionId, 'disclaimerAccepted' => $accepted, 'nextStep' => 'chat']);
    }

    // ─── POST /api/v1/symptom-checker/chat ───────────────────────────────────

    #[Route('/chat', name: 'chat', methods: ['POST'])]
    public function sendMessage(Request $request): JsonResponse
    {
        /** @var User $user */
        $user      = $this->getUser();
        $data      = $request->toArray();
        $sessionId = $data['sessionId'] ?? '';
        $message   = $data['message'] ?? '';

        $session = $this->em->getRepository(SymptomSession::class)
            ->findOneBy(['id' => $sessionId, 'user' => $user, 'status' => 'active']);

        if (!$session) {
            return $this->response->error('Session not found or already closed', 404, 'SESSION_NOT_FOUND');
        }

        // Auto-title on first message
        if (!$session->getTitle()) {
            $session->setTitle(strlen($message) > 80 ? substr($message, 0, 77) . '...' : $message);
        }

        // Load conversation history from DB
        $previous = $this->em->getRepository(SymptomMessage::class)
            ->findBy(['session' => $session], ['createdAt' => 'ASC']);

        $conversationHistory = array_map(fn(SymptomMessage $m) => [
            'role'    => $m->getSender() === 'patient' ? 'user' : 'assistant',
            'content' => $m->getMessage(),
        ], $previous);

        $conversationHistory[] = ['role' => 'user', 'content' => $message];

        // Save user message
        $userMsg = new SymptomMessage();
        $userMsg->setSession($session);
        $userMsg->setSender('patient');
        $userMsg->setMessage($message);
        $this->em->persist($userMsg);

        // Call Groq AI via Symfony HttpClient (replaces axios in Node)
        try {
            $aiResponse = $this->httpClient->request('POST', 'https://api.groq.com/openai/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . ($_ENV['GROQ_API_KEY'] ?? ''),
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'model'       => 'llama-3.3-70b-versatile',
                    'max_tokens'  => 600,
                    'temperature' => 0.6,
                    'messages'    => array_merge(
                        [['role' => 'system', 'content' => self::SYSTEM_PROMPT]],
                        $conversationHistory
                    ),
                ],
            ]);

            $rawText = $aiResponse->toArray()['choices'][0]['message']['content'] ?? '';

        } catch (\Throwable $e) {
            $this->em->rollback();
            return $this->response->error('AI service is unavailable. Please try again.', 503, 'AI_UNAVAILABLE');
        }

        // Parse AI response and extract ACTIONS block
        ['message' => $aiMessage, 'suggestedActions' => $suggestedActions] = $this->parseAiResponse($rawText);

        // Save assistant message
        $assistantMsg = new SymptomMessage();
        $assistantMsg->setSession($session);
        $assistantMsg->setSender('ai');
        $assistantMsg->setMessage($aiMessage);
        $assistantMsg->setSuggestedActions($suggestedActions);
        $this->em->persist($assistantMsg);
        $this->em->flush();

        return $this->response->success([
            'messageId'        => $assistantMsg->getId(),
            'aiResponse'       => $aiMessage,
            'timestamp'        => $assistantMsg->getCreatedAt()->format(\DateTime::ATOM),
            'suggestedActions' => $suggestedActions,
        ]);
    }

    // ─── GET /api/v1/symptom-checker/:sessionId/history ──────────────────────

    #[Route('/{sessionId}/history', name: 'history', methods: ['GET'])]
    public function getChatHistory(string $sessionId): JsonResponse
    {
        /** @var User $user */
        $user    = $this->getUser();
        $session = $this->em->getRepository(SymptomSession::class)
            ->findOneBy(['id' => $sessionId, 'user' => $user]);

        if (!$session) {
            return $this->response->error('Session not found', 404, 'SESSION_NOT_FOUND');
        }

        $messages = $this->em->getRepository(SymptomMessage::class)
            ->findBy(['session' => $session], ['createdAt' => 'ASC']);

        return $this->response->success([
            'sessionId'          => $session->getId(),
            'status'             => $session->getStatus(),
            'disclaimerAccepted' => $session->isDisclaimerAccepted(),
            'createdAt'          => $session->getCreatedAt()->format(\DateTime::ATOM),
            'messages'           => array_map(fn(SymptomMessage $m) => [
                'id'               => $m->getId(),
                'sender'           => $m->getSender(),
                'message'          => $m->getMessage(),
                'suggestedActions' => $m->getSuggestedActions(),
                'timestamp'        => $m->getCreatedAt()->format(\DateTime::ATOM),
            ], $messages),
        ]);
    }

    // ─── Private helper ───────────────────────────────────────────────────────

    private function parseAiResponse(string $rawText): array
    {
        $marker = 'ACTIONS:';
        $idx    = strpos($rawText, $marker);

        if ($idx === false) {
            return ['message' => trim($rawText), 'suggestedActions' => [['label' => 'Book Appointment', 'action' => 'book_appointment', 'specialty' => 'general']]];
        }

        $message  = trim(substr($rawText, 0, $idx));
        $jsonStr  = trim(substr($rawText, $idx + strlen($marker)));

        try {
            $parsed = json_decode($jsonStr, true, 512, JSON_THROW_ON_ERROR);
            return ['message' => $message, 'suggestedActions' => $parsed['actions'] ?? []];
        } catch (\Throwable) {
            return ['message' => $message, 'suggestedActions' => [['label' => 'Book Appointment', 'action' => 'book_appointment', 'specialty' => 'general']]];
        }
    }
}
