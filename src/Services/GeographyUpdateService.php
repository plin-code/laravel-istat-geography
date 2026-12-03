<?php

declare(strict_types=1);

namespace PlinCode\IstatGeography\Services;

use Illuminate\Support\Facades\Log;
use PlinCode\IstatGeography\Models\Geography\Municipality;
use PlinCode\IstatGeography\Models\Geography\Province;
use PlinCode\IstatGeography\Models\Geography\Region;

final class GeographyUpdateService
{
    private ?string $connection = null;

    /** @var list<string> */
    private array $warnings = [];

    /** @var array{regions: array<string, string>, provinces: array<string, string>, municipalities: array<string, string>} */
    private array $created = ['regions' => [], 'provinces' => [], 'municipalities' => []];

    /** @var class-string<Region> */
    private string $regionModel;

    /** @var class-string<Province> */
    private string $provinceModel;

    /** @var class-string<Municipality> */
    private string $municipalityModel;

    public function __construct()
    {
        /** @var class-string<Region> $regionModel */
        $regionModel = config('istat-geography.models.region');
        $this->regionModel = $regionModel;

        /** @var class-string<Province> $provinceModel */
        $provinceModel = config('istat-geography.models.province');
        $this->provinceModel = $provinceModel;

        /** @var class-string<Municipality> $municipalityModel */
        $municipalityModel = config('istat-geography.models.municipality');
        $this->municipalityModel = $municipalityModel;
    }

    public function applyNew(ComparisonResult $comparison, ?string $connection = null): array
    {
        $this->connection = $connection ?? config('istat-geography.connection') ?? config('database.default');
        $this->created = ['regions' => [], 'provinces' => [], 'municipalities' => []];

        $regionIdMap = $this->buildExistingRegionIdMap();
        $provinceIdMap = $this->buildExistingProvinceIdMap();

        $addedRegions = $this->createNewRegions($comparison->regions->new, $regionIdMap);

        $addedProvinces = $this->createNewProvinces($comparison->provinces->new, $regionIdMap, $provinceIdMap);

        $addedMunicipalities = $this->createNewMunicipalities($comparison->municipalities->new, $provinceIdMap, waitingForMovedCode: false);

        return [
            'added' => [
                'regions' => $addedRegions,
                'provinces' => $addedProvinces,
                'municipalities' => $addedMunicipalities,
            ],
            'created' => $this->created,
        ];
    }

    public function applyModifications(ComparisonResult $comparison, ?string $connection = null): array
    {
        $this->connection = $connection ?? config('istat-geography.connection') ?? config('database.default');
        $this->warnings = [];
        $this->created = ['regions' => [], 'provinces' => [], 'municipalities' => []];

        $modifiedRegions = $this->updateModifiedRecords(
            $comparison->regions->modified,
            $this->regionModel
        );

        $modifiedProvinces = $this->updateModifiedRecords(
            $comparison->provinces->modified,
            $this->provinceModel
        );

        $modifiedMunicipalities = $this->updateModifiedRecords(
            $comparison->municipalities->modified,
            $this->municipalityModel
        );

        // New municipalities reusing a code that a moved municipality has just left
        $addedMunicipalities = $this->createNewMunicipalities(
            $comparison->municipalities->new,
            $this->buildExistingProvinceIdMap(),
            waitingForMovedCode: true
        );

        return [
            'modified' => [
                'regions' => $modifiedRegions,
                'provinces' => $modifiedProvinces,
                'municipalities' => $modifiedMunicipalities,
            ],
            'added' => [
                'regions' => 0,
                'provinces' => 0,
                'municipalities' => $addedMunicipalities,
            ],
            'created' => $this->created,
            'warnings' => $this->warnings,
        ];
    }

    public function applySuppressed(ComparisonResult $comparison, ?string $connection = null): array
    {
        $this->connection = $connection ?? config('istat-geography.connection') ?? config('database.default');

        $suppressedRegions = $this->softDeleteRecords(
            $comparison->regions->suppressed,
            $this->regionModel
        );

        $suppressedProvinces = $this->softDeleteRecords(
            $comparison->provinces->suppressed,
            $this->provinceModel
        );

        $suppressedMunicipalities = $this->softDeleteRecords(
            $comparison->municipalities->suppressed,
            $this->municipalityModel
        );

        return [
            'suppressed' => [
                'regions' => $suppressedRegions,
                'provinces' => $suppressedProvinces,
                'municipalities' => $suppressedMunicipalities,
            ],
        ];
    }

    private function updateModifiedRecords(array $modifiedRecords, string $modelClass): int
    {
        $count = 0;
        $provinceIdMap = null;

        foreach ($modifiedRecords as $data) {
            $id = $data['id'];
            $changes = $data['changes'];

            $updateData = [];
            foreach ($changes as $field => $change) {
                $updateData[$field] = $change['new'];
            }

            // The target province was created by this update, after the comparison
            if (isset($data['province_istat_code'])) {
                $provinceIdMap ??= $this->buildExistingProvinceIdMap();
                $updateData['province_id'] = $provinceIdMap[$data['province_istat_code']] ?? null;
                if ($updateData['province_id'] === null) {
                    // Never apply a move partially: the record would keep a province it no longer belongs to
                    $this->warn("Record {$this->labelOf($modelClass, $id)} not updated: province {$data['province_istat_code']} does not exist");

                    continue;
                }
            }

            // A skipped move earlier in this run can still hold the new code
            if (isset($updateData['istat_code']) && $this->isIstatCodeTaken($modelClass, (string) $updateData['istat_code'], $id)) {
                $this->warn("Record {$this->labelOf($modelClass, $id)} not updated: ISTAT code {$updateData['istat_code']} is still used by another record");

                continue;
            }

            if (empty($updateData)) {
                continue;
            }

            /** @var Region|Province|Municipality $model */
            $model = new $modelClass;
            $record = $model
                ->setConnection($this->connection)
                ->withoutTrashed()
                ->find($id);

            if ($record !== null) {
                foreach ($updateData as $field => $value) {
                    $record->setAttribute((string) $field, $value);
                }
                $record->save();
                $count++;
            }
        }

        return $count;
    }

    private function softDeleteRecords(array $suppressedRecords, string $modelClass): int
    {
        $count = 0;

        foreach ($suppressedRecords as $data) {
            $id = $data['id'];

            /** @var Region|Province|Municipality $model */
            $model = new $modelClass;
            $record = $model
                ->setConnection($this->connection)
                ->withoutTrashed()
                ->find($id);

            if ($record !== null) {
                $record->delete();
                $count++;
            }
        }

        return $count;
    }

    private function buildExistingRegionIdMap(): array
    {
        /** @var Region $model */
        $model = new ($this->regionModel);

        return $model
            ->setConnection($this->connection)
            ->withoutTrashed()
            ->pluck('id', 'istat_code')
            ->all();
    }

    private function buildExistingProvinceIdMap(): array
    {
        /** @var Province $model */
        $model = new ($this->provinceModel);

        return $model
            ->setConnection($this->connection)
            ->withoutTrashed()
            ->pluck('id', 'istat_code')
            ->all();
    }

    private function createNewRegions(array $newRegions, array &$regionIdMap): int
    {
        $count = 0;

        foreach ($newRegions as $istatCode => $data) {
            /** @var Region $model */
            $model = new ($this->regionModel);
            $region = $model
                ->setConnection($this->connection)
                ->create([
                    'istat_code' => $data['istat_code'],
                    'name' => $data['name'],
                ]);

            $regionIdMap[$istatCode] = $region->id;
            $this->created['regions'][(string) $istatCode] = $region->id;
            $count++;
        }

        return $count;
    }

    private function createNewProvinces(array $newProvinces, array $regionIdMap, array &$provinceIdMap): int
    {
        $count = 0;

        foreach ($newProvinces as $istatCode => $data) {
            $regionId = $data['region_id'] ?? null;
            if ($regionId === null && isset($data['region_istat_code'])) {
                $regionId = $regionIdMap[$data['region_istat_code']] ?? null;
            }

            /** @var Province $model */
            $model = new ($this->provinceModel);
            $province = $model
                ->setConnection($this->connection)
                ->create([
                    'istat_code' => $data['istat_code'],
                    'name' => $data['name'],
                    'code' => $data['code'],
                    'region_id' => $regionId,
                ]);

            $provinceIdMap[$istatCode] = $province->id;
            $this->created['provinces'][(string) $istatCode] = $province->id;
            $count++;
        }

        return $count;
    }

    private function createNewMunicipalities(array $newMunicipalities, array $provinceIdMap, bool $waitingForMovedCode): int
    {
        $count = 0;

        foreach ($newMunicipalities as $data) {
            if (($data['waits_for_moved_code'] ?? false) !== $waitingForMovedCode) {
                continue;
            }

            // The moved municipality did not leave the code, e.g. because its move was skipped
            if ($waitingForMovedCode && $this->isIstatCodeTaken($this->municipalityModel, (string) $data['istat_code'])) {
                $this->warn("New municipality {$data['name']} not added: ISTAT code {$data['istat_code']} is still used by another record");

                continue;
            }

            $provinceId = $data['province_id'] ?? null;
            if ($provinceId === null && isset($data['province_istat_code'])) {
                $provinceId = $provinceIdMap[$data['province_istat_code']] ?? null;
            }

            /** @var Municipality $model */
            $model = new ($this->municipalityModel);
            $municipality = $model
                ->setConnection($this->connection)
                ->create([
                    'istat_code' => $data['istat_code'],
                    'name' => $data['name'],
                    'bel_code' => $data['bel_code'] ?? null,
                    'province_id' => $provinceId,
                ]);

            $this->created['municipalities'][(string) $data['istat_code']] = $municipality->id;

            $count++;
        }

        return $count;
    }

    /**
     * Soft deleted rows count too: the unique index on istat_code covers them.
     *
     * @param  class-string<Region|Province|Municipality>  $modelClass
     */
    private function isIstatCodeTaken(string $modelClass, string $istatCode, ?string $exceptId = null): bool
    {
        /** @var Region|Province|Municipality $model */
        $model = new $modelClass;

        return $model
            ->setConnection($this->connection)
            ->withTrashed()
            ->where('istat_code', $istatCode)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * @param  class-string<Region|Province|Municipality>  $modelClass
     */
    private function labelOf(string $modelClass, string $id): string
    {
        /** @var Region|Province|Municipality $model */
        $model = new $modelClass;
        $record = $model->setConnection($this->connection)->withTrashed()->find($id);

        return $record === null ? $id : "{$record->getAttribute('name')} ({$record->getAttribute('istat_code')})";
    }

    private function warn(string $message): void
    {
        $this->warnings[] = $message;
        Log::warning("[geography:update] {$message}");
    }
}
