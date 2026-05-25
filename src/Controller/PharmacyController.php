<?php

namespace App\Controller;

use App\Entity\Pharmacy;
use App\Repository\PharmacyRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * PharmacyController — Symfony equivalent of controllers/pharmacyController.js.
 *
 * SYMFONY CONCEPT — Moving helper logic to the Entity:
 * The Node app had a standalone getDistance() function at the top of the file.
 * In Symfony/PHP, we moved it to Pharmacy::distanceTo() — a method on the entity.
 * This is cleaner OOP: the entity knows how to measure its own distance.
 */
#[Route('/pharmacies', name: 'pharmacy_')]
class PharmacyController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService  $response,
        private readonly PharmacyRepository  $pharmacyRepo,
    ) {}

    // ─── GET /api/v1/pharmacies/nearby ────────────────────────────────────────

    #[Route('/nearby', name: 'nearby', methods: ['GET'])]
    public function getNearbyPharmacies(Request $request): JsonResponse
    {
        $lat    = (float) ($request->query->get('lat', 0));
        $lng    = (float) ($request->query->get('lng', 0));
        $radius = (float) ($request->query->get('radius', 5));

        $pharmacies = $this->pharmacyRepo->findAllActive();

        $nearby = [];
        foreach ($pharmacies as $p) {
            $dist = $p->distanceTo($lat, $lng);
            if ($dist <= $radius) $nearby[] = ['p' => $p, 'dist' => $dist];
        }

        usort($nearby, fn($a, $b) => $a['dist'] <=> $b['dist']);

        return $this->response->success([
            'pharmacies' => array_map(fn($i) => $i['p']->toApiArray($i['dist']), $nearby),
        ]);
    }

    // ─── GET /api/v1/pharmacies/search ────────────────────────────────────────

    #[Route('/search', name: 'search', methods: ['GET'])]
    public function searchPharmacies(Request $request): JsonResponse
    {
        $q      = $request->query->get('q');
        $lat    = $request->query->get('lat');
        $lng    = $request->query->get('lng');
        $radius = (float) ($request->query->get('radius', 5));

        if (!$q) return $this->response->error('Search term is required', 400, 'MISSING_SEARCH_TERM');

        $pharmacies = $this->pharmacyRepo->searchActive($q);

        $results = [];
        foreach ($pharmacies as $p) {
            $dist = ($lat && $lng) ? $p->distanceTo((float) $lat, (float) $lng) : null;
            if ($dist !== null && $dist > $radius) continue;
            $results[] = ['p' => $p, 'dist' => $dist];
        }

        if ($lat && $lng) usort($results, fn($a, $b) => ($a['dist'] ?? 999) <=> ($b['dist'] ?? 999));

        return $this->response->success([
            'pharmacies' => array_map(fn($i) => $i['p']->toApiArray($i['dist']), $results),
            'searchTerm' => $q,
            'total'      => count($results),
        ]);
    }

    // ─── GET /api/v1/pharmacies/map ───────────────────────────────────────────

    #[Route('/map', name: 'map', methods: ['GET'])]
    public function getPharmacyMapData(Request $request): JsonResponse
    {
        $lat    = (float) ($request->query->get('lat', 0));
        $lng    = (float) ($request->query->get('lng', 0));
        $radius = (float) ($request->query->get('radius', 3000));

        $nearby = array_filter(
            $this->pharmacyRepo->findAllActive(),
            fn(Pharmacy $p) => $p->distanceTo($lat, $lng) <= $radius
        );

        return $this->response->success([
            'mapConfig'    => ['center' => ['lat' => $lat, 'lng' => $lng], 'zoom' => 14],
            'userLocation' => ['lat' => $lat, 'lng' => $lng, 'pulse' => true],
            'pharmacies'   => array_values(array_map(fn(Pharmacy $p) => [
                'id'       => $p->getId(),
                'name'     => $p->getName(),
                'location' => ['lat' => $p->getGpsLat(), 'lng' => $p->getGpsLng()],
                'icon'     => 'pin',
            ], $nearby)),
            'controls' => [
                ['type' => 'zoom_in', 'icon' => ''],
                ['type' => 'zoom_out', 'icon' => ''],
                ['type' => 'current_location', 'icon' => ''],
            ],
        ]);
    }

    // ─── POST /api/v1/pharmacies/select ──────────────────────────────────────

    #[Route('/select', name: 'select', methods: ['POST'])]
    public function selectPharmacy(Request $request): JsonResponse
    {
        $data     = $request->toArray();
        $pharmacy = $this->pharmacyRepo->find($data['pharmacyId'] ?? null);

        if (!$pharmacy) return $this->response->error('Pharmacy not found', 404, 'NOT_FOUND');

        return $this->response->success([
            'pharmacy' => [
                'id'      => $pharmacy->getId(),
                'name'    => $pharmacy->getName(),
                'address' => $pharmacy->getFormattedAddress(),
                'phone'   => $pharmacy->getPhone(),
            ],
            'fulfillmentType' => $data['fulfillmentType'] ?? 'home_delivery',
            'estimatedReady'  => 'Today by 4:30 PM',
        ]);
    }
}
