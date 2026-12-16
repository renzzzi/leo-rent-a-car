<?php

namespace App\Vehicles;

use Exception;
use DateTime;

/**
 * Class VehiclesService
 * Business logic and validations for fleet management.
 * Contains NO SQL queries.
 */
class VehiclesService {
    private VehiclesRepository $repository;

    public function __construct(?VehiclesRepository $repository = null) {
        $this->repository = $repository ?? new VehiclesRepository();
    }

    /**
     * Retrieve all vehicles with enriched metadata.
     */
    public function getVehicles(array $filters = []): array {
        $vehicles = $this->repository->findAll($filters);

        $today = new DateTime('today');

        foreach ($vehicles as &$v) {
            $v['full_name']          = trim(($v['make'] ?? '') . ' ' . ($v['model'] ?? '') . ' (' . ($v['year'] ?? '') . ')');
            $v['formatted_mileage']  = number_format((int)($v['mileage'] ?? 0)) . ' km';
            $v['status_badge']       = $this->getStatusBadgeConfig($v['status'] ?? 'Available');
            $v['resolved_image']     = self::resolveVehicleImage($v);
            $v['resolved_rate_note'] = self::resolveSuggestedRateNote($v);

            // Registration expiry check
            $v['reg_expiry_info'] = $this->checkExpiryStatus($v['registration_expiry'] ?? null, $today);
            // Insurance expiry check
            $v['ins_expiry_info'] = $this->checkExpiryStatus($v['insurance_expiry'] ?? null, $today);
        }

        return $vehicles;
    }

    /**
     * Retrieve single vehicle by ID.
     */
    public function getVehicle(int $id): array {
        $vehicle = $this->repository->findById($id);
        if (!$vehicle) {
            throw new Exception("Vehicle #{$id} was not found.");
        }

        $today = new DateTime('today');
        $vehicle['full_name']         = trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? '') . ' (' . ($vehicle['year'] ?? '') . ')');
        $vehicle['formatted_mileage'] = number_format((int)($vehicle['mileage'] ?? 0)) . ' km';
        $vehicle['status_badge']      = $this->getStatusBadgeConfig($vehicle['status'] ?? 'Available');
        $vehicle['resolved_image']    = self::resolveVehicleImage($vehicle);
        $vehicle['resolved_rate_note']= self::resolveSuggestedRateNote($vehicle);
        $vehicle['reg_expiry_info']   = $this->checkExpiryStatus($vehicle['registration_expiry'] ?? null, $today);
        $vehicle['ins_expiry_info']   = $this->checkExpiryStatus($vehicle['insurance_expiry'] ?? null, $today);

        return $vehicle;
    }

    /**
     * Create a new vehicle.
     */
    public function createVehicle(array $input, array $files = []): int {
        $this->validateVehicleInput($input);

        $plate = strtoupper(trim($input['license_plate']));
        if ($this->repository->checkPlateExists($plate)) {
            throw new Exception("License plate '{$plate}' is already registered to another vehicle.");
        }

        $vin = strtoupper(trim($input['vin']));
        if ($this->repository->checkVinExists($vin)) {
            throw new Exception("VIN '{$vin}' is already registered to another vehicle.");
        }

        $status = $input['status'] ?? 'Available';
        $allowedStatuses = ['Available', 'Rented', 'Maintenance', 'Inactive'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Available';
        }

        $imageUrl = $this->processPhotoInput($files['vehicle_photo'] ?? null, $input['image_url'] ?? null, null);

        $vehicleData = [
            'make'                => trim($input['make']),
            'model'               => trim($input['model']),
            'year'                => (int)$input['year'],
            'license_plate'       => $plate,
            'vin'                 => $vin,
            'type'                => trim($input['type']),
            'seating_capacity'    => (int)$input['seating_capacity'],
            'mileage'             => max(0, (int)($input['mileage'] ?? 0)),
            'registration_expiry' => $input['registration_expiry'],
            'insurance_expiry'    => $input['insurance_expiry'],
            'status'              => $status,
            'image_url'           => $imageUrl,
            'suggested_rate_note' => isset($input['suggested_rate_note']) && trim((string)$input['suggested_rate_note']) !== ''
                ? trim((string)$input['suggested_rate_note'])
                : null,
        ];

        return $this->repository->create($vehicleData);
    }

    /**
     * Update an existing vehicle.
     */
    public function updateVehicle(int $id, array $input, array $files = []): bool {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new Exception("Vehicle #{$id} was not found.");
        }

        $this->validateVehicleInput($input);

        $plate = strtoupper(trim($input['license_plate']));
        if ($this->repository->checkPlateExists($plate, $id)) {
            throw new Exception("License plate '{$plate}' is already registered to another vehicle.");
        }

        $vin = strtoupper(trim($input['vin']));
        if ($this->repository->checkVinExists($vin, $id)) {
            throw new Exception("VIN '{$vin}' is already registered to another vehicle.");
        }

        $status = $input['status'] ?? $existing['status'];
        $allowedStatuses = ['Available', 'Rented', 'Maintenance', 'Inactive'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = $existing['status'];
        }

        $imageUrl = $this->processPhotoInput(
            $files['vehicle_photo'] ?? null,
            $input['image_url'] ?? null,
            $existing['image_url'] ?? null
        );

        $vehicleData = [
            'make'                => trim($input['make']),
            'model'               => trim($input['model']),
            'year'                => (int)$input['year'],
            'license_plate'       => $plate,
            'vin'                 => $vin,
            'type'                => trim($input['type']),
            'seating_capacity'    => (int)$input['seating_capacity'],
            'mileage'             => max(0, (int)($input['mileage'] ?? 0)),
            'registration_expiry' => $input['registration_expiry'],
            'insurance_expiry'    => $input['insurance_expiry'],
            'status'              => $status,
            'image_url'           => $imageUrl,
            'suggested_rate_note' => isset($input['suggested_rate_note']) && trim((string)$input['suggested_rate_note']) !== ''
                ? trim((string)$input['suggested_rate_note'])
                : null,
        ];

        return $this->repository->update($id, $vehicleData);
    }

    /**
     * Change vehicle status directly.
     */
    public function updateStatus(int $id, string $status): bool {
        $allowed = ['Available', 'Rented', 'Maintenance', 'Inactive'];
        if (!in_array($status, $allowed, true)) {
            throw new Exception("Invalid vehicle status: '{$status}'.");
        }

        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new Exception("Vehicle #{$id} was not found.");
        }

        return $this->repository->updateStatus($id, $status);
    }

    /**
     * Delete a vehicle record.
     */
    public function deleteVehicle(int $id): bool {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new Exception("Vehicle #{$id} was not found.");
        }

        if ($this->repository->hasActiveBookings($id)) {
            throw new Exception("Cannot delete vehicle '{$existing['license_plate']}'. It is assigned to active or upcoming bookings.");
        }

        if ($this->repository->hasAnyBookings($id)) {
            throw new Exception("Cannot delete vehicle '{$existing['license_plate']}' because historical bookings are linked to it. Consider setting its status to 'Inactive' instead.");
        }

        return $this->repository->delete($id);
    }

    /**
     * Get dashboard summary statistics.
     */
    public function getStats(): array {
        $raw = $this->repository->getStats();
        return [
            'total_vehicles'      => (int)($raw['total_vehicles'] ?? 0),
            'available_count'     => (int)($raw['available_count'] ?? 0),
            'rented_count'        => (int)($raw['rented_count'] ?? 0),
            'maintenance_count'   => (int)($raw['maintenance_count'] ?? 0),
            'inactive_count'      => (int)($raw['inactive_count'] ?? 0),
            'total_fleet_mileage' => number_format((int)($raw['total_fleet_mileage'] ?? 0)) . ' km',
        ];
    }

    /**
     * Input validation.
     */
    private function validateVehicleInput(array $input): void {
        if (empty($input['make']) || trim($input['make']) === '') {
            throw new Exception("Vehicle Make (e.g. Toyota, Ford) is required.");
        }
        if (empty($input['model']) || trim($input['model']) === '') {
            throw new Exception("Vehicle Model (e.g. Fortuner, Vios) is required.");
        }

        $year = (int)($input['year'] ?? 0);
        $currentYear = (int)date('Y');
        if ($year < 1990 || $year > ($currentYear + 2)) {
            throw new Exception("Vehicle year must be between 1990 and " . ($currentYear + 2) . ".");
        }

        if (empty($input['license_plate']) || trim($input['license_plate']) === '') {
            throw new Exception("License plate is required.");
        }
        if (empty($input['vin']) || trim($input['vin']) === '') {
            throw new Exception("VIN / Chassis number is required.");
        }
        if (empty($input['type']) || trim($input['type']) === '') {
            throw new Exception("Vehicle type (e.g. SUV, Van, Sedan) is required.");
        }

        $capacity = (int)($input['seating_capacity'] ?? 0);
        if ($capacity < 1 || $capacity > 60) {
            throw new Exception("Seating capacity must be at least 1 passenger.");
        }

        if (empty($input['registration_expiry'])) {
            throw new Exception("Registration expiry date is required.");
        }
        if (empty($input['insurance_expiry'])) {
            throw new Exception("Insurance expiry date is required.");
        }
    }

    /**
     * Compute expiry warning status.
     */
    private function checkExpiryStatus(?string $dateStr, DateTime $today): array {
        if (!$dateStr) {
            return ['status' => 'unknown', 'text' => '-', 'class' => 'text-slate-400'];
        }

        try {
            $expDate = new DateTime($dateStr);
            $diffDays = (int)$today->diff($expDate)->format('%r%a');

            if ($diffDays < 0) {
                return [
                    'status' => 'expired',
                    'text'   => 'EXPIRED (' . abs($diffDays) . 'd ago)',
                    'class'  => 'text-red-700 bg-red-100 font-bold px-1.5 py-0.5 rounded-[2px] border border-red-200',
                ];
            }
            if ($diffDays <= 30) {
                return [
                    'status' => 'expiring_soon',
                    'text'   => 'Expiring in ' . $diffDays . 'd',
                    'class'  => 'text-amber-800 bg-amber-100 font-bold px-1.5 py-0.5 rounded-[2px] border border-amber-200',
                ];
            }
            return [
                'status' => 'valid',
                'text'   => $expDate->format('m/d/Y'),
                'class'  => 'text-slate-700 font-medium',
            ];
        } catch (\Throwable $e) {
            return ['status' => 'unknown', 'text' => $dateStr, 'class' => 'text-slate-400'];
        }
    }

    /**
     * Badge configuration with sharp styling tokens.
     */
    private function getStatusBadgeConfig(string $status): array {
        return match ($status) {
            'Available' => [
                'bg'     => 'bg-emerald-50',
                'text'   => 'text-emerald-700',
                'border' => 'border-emerald-200',
                'dot'    => 'bg-emerald-500',
            ],
            'Rented' => [
                'bg'     => 'bg-blue-50',
                'text'   => 'text-blue-700',
                'border' => 'border-blue-200',
                'dot'    => 'bg-blue-500',
            ],
            'Maintenance' => [
                'bg'     => 'bg-amber-50',
                'text'   => 'text-amber-800',
                'border' => 'border-amber-200',
                'dot'    => 'bg-amber-500',
            ],
            default => [ // Inactive
                'bg'     => 'bg-slate-100',
                'text'   => 'text-slate-600',
                'border' => 'border-slate-300',
                'dot'    => 'bg-slate-400',
            ],
        };
    }

    /**
     * Resolve the best car photograph path for any vehicle or joined booking/maintenance row.
     */
    public static function resolveVehicleImage(array $row): string {
        $custom = trim((string)($row['image_url'] ?? $row['vehicle_image_url'] ?? ''));
        if ($custom !== '') {
            // Normalize legacy .png seeder strings if .jpg exists
            if (str_starts_with($custom, 'assets/images/cars/') && str_ends_with($custom, '.png')) {
                $jpgCandidate = substr($custom, 0, -4) . '.jpg';
                if (file_exists(__DIR__ . '/../../public/' . $jpgCandidate)) {
                    return $jpgCandidate;
                }
            }
            return $custom;
        }

        $make  = strtolower((string)($row['make'] ?? $row['vehicle_make'] ?? ''));
        $model = strtolower((string)($row['model'] ?? $row['vehicle_model'] ?? ''));
        $type  = strtolower((string)($row['type'] ?? $row['vehicle_type'] ?? ''));
        $name  = $make . ' ' . $model;

        if (str_contains($name, 'fortuner')) return 'assets/images/cars/fortuner.jpg';
        if (str_contains($name, 'hiace') || str_contains($name, 'grandia')) return 'assets/images/cars/hiace.jpg';
        if (str_contains($name, 'innova') || str_contains($name, 'avanza') || str_contains($name, 'veloz') || str_contains($name, 'xpander')) return 'assets/images/cars/innova.jpg';
        if (str_contains($name, 'vios') || str_contains($name, 'altis') || str_contains($name, 'city') || str_contains($name, 'civic') || str_contains($name, 'mirage')) return 'assets/images/cars/vios.jpg';
        if (str_contains($name, 'everest') || str_contains($name, 'terra') || str_contains($name, 'mux') || str_contains($name, 'mu-x')) return 'assets/images/cars/everest.jpg';
        if (str_contains($name, 'urvan') || str_contains($name, 'nv350') || str_contains($name, 'staria') || str_contains($name, 'starex')) return 'assets/images/cars/urvan.jpg';
        if (str_contains($name, 'montero')) return 'assets/images/cars/montero.jpg';
        if (str_contains($name, 'hilux') || str_contains($name, 'ranger') || str_contains($name, 'navara') || str_contains($name, 'strada') || str_contains($name, 'triton')) return 'assets/images/cars/pickup.jpg';

        return match ($type) {
            'van'    => 'assets/images/cars/hiace.jpg',
            'mpv'    => 'assets/images/cars/innova.jpg',
            'sedan'  => 'assets/images/cars/vios.jpg',
            'pickup' => 'assets/images/cars/pickup.jpg',
            default  => 'assets/images/cars/fortuner.jpg',
        };
    }

    /**
     * Resolve suggested rental rate guidance note for managers.
     */
    public static function resolveSuggestedRateNote(array $row): string {
        $custom = trim((string)($row['suggested_rate_note'] ?? $row['vehicle_rate_note'] ?? ''));
        if ($custom !== '') {
            return \App\Core\Database::sanitizeRateNote($custom);
        }

        $model = strtolower((string)($row['model'] ?? $row['vehicle_model'] ?? ''));
        $type  = strtolower((string)($row['type'] ?? $row['vehicle_type'] ?? ''));

        if (str_contains($model, 'fortuner')) return '₱3,800/day self-drive • ₱4,500/day with driver';
        if (str_contains($model, 'hiace') || str_contains($model, 'grandia')) return '₱4,500/day city • ₱5,500/day provincial tour';
        if (str_contains($model, 'innova')) return '₱2,800/day self-drive • ₱3,500/day with driver';
        if (str_contains($model, 'vios')) return '₱1,800/day self-drive • ₱2,300/day out-of-town';
        if (str_contains($model, 'everest')) return '₱4,000/day self-drive • ₱4,800/day 4x4 provincial';
        if (str_contains($model, 'urvan')) return '₱4,000/day charter • ₱5,000/day provincial';
        if (str_contains($model, 'montero')) return '₱3,500/day self-drive • ₱4,200/day with driver';

        return match ($type) {
            'van'    => '₱4,200/day city • ₱5,200/day provincial',
            'suv'    => '₱3,500/day self-drive • ₱4,300/day with driver',
            'mpv'    => '₱2,700/day self-drive • ₱3,400/day with driver',
            'pickup' => '₱3,500/day self-drive • ₱4,200/day heavy-duty',
            default  => '₱1,800/day self-drive • ₱2,400/day with driver',
        };
    }

    /**
     * Handle optional uploaded vehicle photo file or preset/URL string.
     */
    private function processPhotoInput(?array $file, ?string $urlInput, ?string $existingUrl): ?string {
        if ($file && isset($file['error']) && $file['error'] === UPLOAD_ERR_OK && !empty($file['tmp_name'])) {
            $maxSize = 8 * 1024 * 1024; // 8 MB
            if (($file['size'] ?? 0) > $maxSize) {
                throw new Exception("Uploaded vehicle photo exceeds the 8MB maximum size.");
            }

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (!in_array($ext, $allowedExts, true)) {
                throw new Exception("Invalid photo format. Allowed formats: JPG, PNG, WEBP, GIF.");
            }

            $uploadDir = __DIR__ . '/../../public/assets/images/cars/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $filename = 'car_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath = $uploadDir . '/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                throw new Exception("Failed to save uploaded vehicle photo.");
            }

            return 'assets/images/cars/uploads/' . $filename;
        }

        if ($urlInput !== null && trim($urlInput) !== '') {
            return trim($urlInput);
        }

        return $existingUrl;
    }
}

