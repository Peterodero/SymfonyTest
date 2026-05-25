<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\SavedLocation;
use App\Entity\User;
use App\Repository\SavedLocationRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * LocationController — Symfony equivalent of controllers/locationController.js.
 *
 * SYMFONY CONCEPT — Route grouping across two prefixes:
 * Some routes here use /locations and some use /prescriptions.
 * We handle this by NOT using a class-level #[Route] and instead
 * defining the full path on each method.
 */
class LocationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface  $em,
        private readonly ApiResponseService      $response,
        private readonly SavedLocationRepository $locationRepo,
    ) {}

    // ─── GET /api/v1/locations/search ────────────────────────────────────────

    #[Route('/locations/search', name: 'locations_search', methods: ['GET'])]
    public function searchLocations(Request $request): JsonResponse
    {
        $q   = $request->query->get('q', '');
        $lat = (float) ($request->query->get('lat', -1.2921));
        $lng = (float) ($request->query->get('lng', 36.8219));

        // TODO: Replace with real Google Maps Geocoding API call via HttpClientInterface
        $mockResults = [[
            'id'          => 'LOC-' . time(),
            'name'        => $q,
            'address'     => "{$q}, Nairobi, Kenya",
            'type'        => 'building',
            'coordinates' => ['lat' => $lat, 'lng' => $lng],
        ]];

        return $this->response->success(['results' => $mockResults]);
    }

    // ─── GET /api/v1/locations/saved ─────────────────────────────────────────

    #[Route('/locations/saved', name: 'locations_saved_list', methods: ['GET'])]
    public function getSavedLocations(): JsonResponse
    {
        /** @var User $user */
        $user      = $this->getUser();
        $locations = $this->locationRepo->findForPatient($user);

        return $this->response->success([
            'locations' => array_map(fn(SavedLocation $l) => $l->toArray(), $locations),
        ]);
    }

    // ─── POST /api/v1/locations/saved ────────────────────────────────────────

    #[Route('/locations/saved', name: 'locations_save', methods: ['POST'])]
    public function saveLocation(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $isDefault   = (bool) ($data['isDefault'] ?? false);
        $coordinates = $data['coordinates'] ?? [];

        // Clear existing default if this is new default
        if ($isDefault) {
            $this->locationRepo->clearDefaults($user);
        }

        $location = new SavedLocation();
        $location->setPatient($user);
        $location->setLabel($data['label'] ?? 'Home');
        $location->setAddress($data['address'] ?? '');
        $location->setGpsLat(isset($coordinates['lat']) ? (string) $coordinates['lat'] : null);
        $location->setGpsLng(isset($coordinates['lng']) ? (string) $coordinates['lng'] : null);
        $location->setIsDefault($isDefault);
        $location->setInstructions($data['instructions'] ?? null);

        $this->em->persist($location);
        $this->em->flush();

        return $this->response->success($location->toArray(), 'Location saved successfully', 201);
    }

    // ─── PUT /api/v1/locations/saved/:locationId ──────────────────────────────

    #[Route('/locations/saved/{locationId}', name: 'locations_update', methods: ['PUT'])]
    public function updateSavedLocation(string $locationId, Request $request): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $location = $this->locationRepo->findOneBy(['id' => $locationId, 'patient' => $user]);

        if (!$location) {
            return $this->response->error('Location not found', 404, 'NOT_FOUND');
        }

        $data        = $request->toArray();
        $isDefault   = $data['isDefault'] ?? $location->isDefault();
        $coordinates = $data['coordinates'] ?? [];

        if ($isDefault && !$location->isDefault()) {
            $this->locationRepo->clearDefaults($user);
        }

        if (isset($data['label']))        $location->setLabel($data['label']);
        if (isset($data['address']))      $location->setAddress($data['address']);
        if (isset($coordinates['lat']))   $location->setGpsLat((string) $coordinates['lat']);
        if (isset($coordinates['lng']))   $location->setGpsLng((string) $coordinates['lng']);
        if (isset($data['instructions'])) $location->setInstructions($data['instructions']);
        $location->setIsDefault((bool) $isDefault);

        $this->em->flush();

        return $this->response->success($location->toArray(), 'Location updated successfully');
    }

    // ─── DELETE /api/v1/locations/saved/:locationId ───────────────────────────

    #[Route('/locations/saved/{locationId}', name: 'locations_delete', methods: ['DELETE'])]
    public function deleteSavedLocation(string $locationId): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $location = $this->locationRepo->findOneBy(['id' => $locationId, 'patient' => $user]);

        if (!$location) {
            return $this->response->error('Location not found', 404, 'NOT_FOUND');
        }

        $this->em->remove($location);
        $this->em->flush();

        return $this->response->success(null, 'Location deleted successfully');
    }

    // ─── POST /api/v1/locations/delivery ─────────────────────────────────────

    #[Route('/locations/delivery', name: 'locations_delivery', methods: ['POST'])]
    public function setDeliveryLocation(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $address     = $data['address'] ?? '';
        $coordinates = $data['coordinates'] ?? [];
        $label       = $data['label'] ?? 'Home';
        $saveForLater= (bool) ($data['saveForLater'] ?? false);

        // Update the user's address field
        $user->setAddress($address);
        if (isset($coordinates['lat'])) $user->setGpsLat((string) $coordinates['lat']);
        if (isset($coordinates['lng'])) $user->setGpsLng((string) $coordinates['lng']);

        $savedLocation = null;
        if ($saveForLater) {
            $this->locationRepo->clearDefaults($user);

            $savedLocation = new SavedLocation();
            $savedLocation->setPatient($user);
            $savedLocation->setLabel($label);
            $savedLocation->setAddress($address);
            $savedLocation->setGpsLat(isset($coordinates['lat']) ? (string) $coordinates['lat'] : null);
            $savedLocation->setGpsLng(isset($coordinates['lng']) ? (string) $coordinates['lng'] : null);
            $savedLocation->setIsDefault(true);
            $this->em->persist($savedLocation);
        }

        $this->em->flush();

        return $this->response->success([
            'locationId' => $savedLocation?->getId() ?? 'LOC-' . time(),
            'address'    => $address,
            'label'      => $label,
            'confirmed'  => true,
            'saved'      => $saveForLater,
        ], 'Delivery location set');
    }

    // ─── POST /api/v1/prescriptions/refill/:orderId/location ─────────────────

    #[Route('/prescriptions/refill/{orderId}/location', name: 'refill_location', methods: ['POST'])]
    public function confirmRefillLocation(string $orderId, Request $request): JsonResponse
    {
        /** @var User $user */
        $user  = $this->getUser();
        $data  = $request->toArray();
        $order = $this->em->getRepository(Order::class)->findOneBy(['id' => $orderId, 'patient' => $user]);

        if (!$order) {
            return $this->response->error('Order not found', 404, 'NOT_FOUND');
        }

        $address      = $data['address'] ?? '';
        $instructions = $data['deliveryInstructions'] ?? null;
        $fullAddress  = $instructions ? "{$address} — {$instructions}" : $address;

        $order->setPatientAddress($fullAddress);
        $this->em->flush();

        return $this->response->success([
            'orderId'         => $order->getId(),
            'deliveryAddress' => $order->getPatientAddress(),
            'confirmed'       => true,
        ], 'Delivery address confirmed');
    }
}
