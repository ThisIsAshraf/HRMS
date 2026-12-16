<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportEmployeeManagersSeeder extends Seeder
{
    /**
     * Canonical directory of external / US / HQ managers from the provided sheets.
     *
     * @var array<string, array{name:string,email:string}>
     */
    private const MANAGER_DIRECTORY = [
        'abdul hameedi' => ['name' => 'Abdul Hameedi', 'email' => 'abdul@noorinc.com'],
        'amanda van gorder' => ['name' => 'Amanda Van Gorder', 'email' => 'amanda@ghghomecare.com'],
        'anival medrano' => ['name' => 'Anival Medrano', 'email' => 'amedrano@noorstaffing.com'],
        'carlos rodriguez' => ['name' => 'Carlos Rodriguez', 'email' => 'crodriguez@noorstaffing.com'],
        'chris maldonado' => ['name' => 'Christopher Maldonado', 'email' => 'cmaldonado@noorstaffing.com'],
        'christopher maldonado' => ['name' => 'Christopher Maldonado', 'email' => 'cmaldonado@noorstaffing.com'],
        'daniel nadruz' => ['name' => 'Daniel Nadruz', 'email' => 'daniel.nadruz@noorstaffing.com'],
        'david giampietro' => ['name' => 'David Giampietro', 'email' => 'dgiampietro@noorstaffing.com'],
        'deris safa' => ['name' => 'Deris Safa', 'email' => 'dsefa@noorstaffing.com'],
        'howard chesloff' => ['name' => 'Howard Chesloff', 'email' => 'hchesloff@choiceco.com'],
        'james champlin' => ['name' => 'James Champlin', 'email' => 'jchamplin@choiceco.com'],
        'janelly ysabel-fernandez' => ['name' => 'Janelly Ysabel-Fernandez', 'email' => 'janelly@diversity-services.com'],
        'john schuller' => ['name' => 'John Schuller', 'email' => 'jschuller@noorstaffinggroup.com'],
        'joshua albucker' => ['name' => 'Joshua Albucker', 'email' => 'jalbucker@noorstaffing.com'],
        'julissa carpio' => ['name' => 'Julissa Carpio', 'email' => 'jcarpio@noorstaffing.com'],
        'katie burkhardt' => ['name' => 'Katie Burkhardt', 'email' => 'kburkhardt@noorinc.com'],
        'katie yelenic' => ['name' => 'Katie Yelenic', 'email' => 'kyelenic@noorstaffinggroup.com'],
        'laura biodrowski' => ['name' => 'Laura Biodrowski', 'email' => 'laura@globalhealthcaregroup.com'],
        'laurie sills' => ['name' => 'Laurie Sills', 'email' => 'lsills@noorstaffinggroup.com'],
        'lindsey cortes' => ['name' => 'Lindsey Cortes', 'email' => 'legan@noorstaffing.com'],
        'maia king' => ['name' => 'Maia King', 'email' => 'mking@noorstaffing.com'],
        'megan watson' => ['name' => 'Meagan Watson', 'email' => 'meagan@noorinc.com'],
        'meagan watson' => ['name' => 'Meagan Watson', 'email' => 'meagan@noorinc.com'],
        'min filban' => ['name' => 'Min Filban', 'email' => 'mfilban@noorstaffing.com'],
        'olena kravchuk' => ['name' => 'Olena Kravchuk', 'email' => 'okravchuk@noorstaffing.com'],
        'paul cisar' => ['name' => 'Paul Cisar', 'email' => 'pcisar@noorstaffing.com'],
        'pui chiu' => ['name' => 'Pui Chiu', 'email' => 'pchiu@noorstaffing.com'],
        'rezwan khandaker' => ['name' => 'Rezwan Khandaker', 'email' => 'rezwan@noorstaffing.com'],
        'rob van gorder' => ['name' => 'Robert Van Gorder', 'email' => 'robert@ghghomecare.com'],
        'robert van gorder' => ['name' => 'Robert Van Gorder', 'email' => 'robert@ghghomecare.com'],
        'rolf parrenas' => ['name' => 'Rolf Parrenas', 'email' => 'rparrenas@noorstaffing.com'],
        'ron sanchez' => ['name' => 'Ron Sanchez', 'email' => 'rsanchez@noorstaffing.com'],
        'tony ahmed' => ['name' => 'Tony Ahmed', 'email' => 'tahmed@noorstaffing.com'],
        'zarina' => ['name' => 'Zarina Assaubayeva', 'email' => 'zarina@noorinc.com'],
        'zarina assaubayeva' => ['name' => 'Zarina Assaubayeva', 'email' => 'zarina@noorinc.com'],
    ];

    /**
     * Aliases mapping shortened manager names to existing internal BD employees.
     *
     * @var array<string, string>
     */
    private const INTERNAL_MANAGER_ALIASES = [
        'shakil ahmed' => 'md shakil ahmed',
        'tahiya tun' => 'tahiya tun noor',
        'fayaz amin' => 'fayaz bin amin',
        'habibur rahman' => 'md. habibur rahman',
    ];

    /**
     * All 116 employee -> manager(s) mappings provided.
     *
     * @var array<int, array{0:string,1:string}>
     */
    private const EMPLOYEE_MANAGER_PAIRS = [
        ['Muhammad Alamgir Hossen', 'Shakil Ahmed'],
        ['Anik Saha', 'Daniel Nadruz'],
        ['Fahad Abu Saeed', 'James Champlin'],
        ['FAYAZ BIN AMIN', 'Deris Safa'],
        ['Fariha Tasnim Efa', 'Joshua Albucker'],
        ['Muhaimanul Hoque Fahad', 'James Champlin'],
        ['Md. Habibur Rahman', 'Laura Biodrowski'],
        ['Johir Rayhan Bhuiyan', 'Laura Biodrowski'],
        ['Kaniz Fatema', 'Rezwan Khandaker'],
        ['MD SHAKIL AHMED', 'Zarina Assaubayeva'],
        ['Minarul Islam', 'Carlos Rodriguez'],
        ['Nahin Ibn Zaman', 'Rezwan Khandaker'],
        ['NAFISUN NAHAR SRABONY', 'Abdul Hameedi'],
        ['Noor Shahriar Bin Islam', 'Joshua Albucker'],
        ['K. M Shariar Khan', 'Rezwan Khandaker'],
        ['Safkat-ul Islam Saif', 'Daniel Nadruz'],
        ['SAMANTA ISLAM SUMONA', 'Anival Medrano'],
        ['Tahiya Tun Noor', 'Deris Safa'],
        ['CHY MD ZABER AL NAHIAN', 'Megan Watson'],
        ['MD. Ahnaf Sahriar Safin', 'Olena Kravchuk'],
        ['Tanjima Hoque', 'Rob and Amanda Van Gorder'],
        ['Md. Rafsan Ehsan', 'Rolf Parrenas'],
        ['JUAIRYA ASHGER KHAN', 'Howard Chesloff'],
        ['Nadim Anjum Rubayet', 'Abdul Hameedi'],
        ['MD ALIF MAHABUB', 'Paul Cisar'],
        ['Khandoker Reazul Alam', 'Rezwan Khandaker'],
        ['Shamima Aktar Shanta', 'Rezwan Khandaker'],
        ['Rubaiyat Nayeem Hasan', 'Rezwan Khandaker'],
        ['Irfat Zaman Nafees', 'Rezwan Khandaker'],
        ['Sefat E Rasul', 'Tahiya Tun'],
        ['Hazera Tasnim Dana', 'Rezwan Khandaker'],
        ['Fatin Mallick', 'Rolf Parrenas'],
        ['Tasmiha Islam', 'Pui Chiu'],
        ['Ashraful Alam Shihab', 'Chris Maldonado'],
        ['Efaz Iftida', 'Katie Burkhardt'],
        ['Syed Ayman Rahman', 'Zarina Assaubayeva'],
        ['Md. Shariful Islam', 'Abdul Hameedi'],
        ['Naharin Sorwat Lamia', 'Min Filban'],
        ['Faria Khanam', 'Pui Chiu'],
        ['Karishma Farhina', 'Chris Maldonado'],
        ['Tamanna Raisa Islam', 'Lindsey Cortes And Maia King'],
        ['Mahadi Hasan', 'Laura Biodrowski'],
        ['Mohammad Shamsul Arefin', 'Zarina Assaubayeva'],
        ['Hero Clement Gomes', 'Zarina Assaubayeva'],
        ['Sumaiya Jannat', 'Rob and Amanda Van Gorder'],
        ['MD SAIED AL HASSAN BHUIYAN', 'Rezwan Khandaker'],
        ['Syed Rakib Elahi', 'Ron Sanchez and David Giampietro'],
        ['Irin Sultana Meem', 'Laura Biodrowski'],
        ['Akib Jabed', 'Katie Yelenic'],
        ['Sumaya Tabassum Fida', 'John Schuller'],
        ['Ummey Tangim Esha', 'Min Filban'],
        ['Sohel Rana', 'Ron Sanchez and David Giampietro'],
        ['G M TOUFIQUR RAHMAN', 'Ron Sanchez and David Giampietro'],
        ['Fahim Mahmud', 'John Schuller'],
        ['Mehrab Hossain', 'Ron Sanchez and David Giampietro'],
        ['Asrafia Mim', 'Abdul Hameedi'],
        ['Munabbir Ahmmed Ayan', 'Abdul Hameedi'],
        ['Mst. Zarin Tasnim', 'Olena Kravchuk'],
        ['ARYANA ANUVA ZAHID', 'John Schuller'],
        ['Mohsin Ahmed', 'Rezwan Khandaker'],
        ['Riyad Patwary', 'Abdul Hameedi'],
        ['Md. Tanveer Ahsan', 'Abdul Hameedi'],
        ['WASILUR RAHMAN NAFIS', 'Ron Sanchez'],
        ['Nazmin Akther', 'Lindsey Cortes'],
        ['Fatema Jahan Lubna', 'Ron Sanchez'],
        ['MANSURA AKTER', 'Abdul Hameedi'],
        ['Farhan Alam Ashik', 'Rezwan Khandaker'],
        ['Raha Mony', 'Olena Kravchuk'],
        ['MD. NAHID SHARIF', 'Rezwan Khandaker and Deris Safa'],
        ['Aiatul Al-Amin Ador', 'Chris Maldonado'],
        ['Tahmida Siddiqua', 'Julissa Carpio'],
        ['Sheikh Saif Ahmed', 'Min Filban'],
        ['Tanjima Musharrot', 'Laura Biodrowski'],
        ['Tasnia Tabassum', 'Abdul Hameedi'],
        ['MD Nawshad Chowdhury', 'Rolf Parrenas'],
        ['Abdulla Al Nahian Chowdhury', 'Rob and Amanda Van Gorder'],
        ['Tahira Tanjin Nahar', 'Rob and Amanda Van Gorder'],
        ['Md. Rezwan Kabir', 'Pui Chiu'],
        ['Shamim Ali Mullick', 'Laurie Sills'],
        ['Most. Nishat Zarin Haque', 'Laurie Sills & Katie Yelenic'],
        ['Tasfia Tamanna', 'Olena Kravchuk'],
        ['Shagufa Jamin', 'Laurie Sills & Katie Yelenic'],
        ['TAMANNA TARIN PRAPTI', 'Laurie Sills & Katie Yelenic'],
        ['MD. WASIM REZA', 'Rezwan Khandaker'],
        ['Kazi Ayman Alam', 'Rezwan Khandaker'],
        ['Tasnim Ahmed Jarin', 'Laurie Sills & Katie Yelenic'],
        ['Md Rafi Bhuiyan', 'Rezwan Khandaker'],
        ['Sheuli Akter', 'Abdul Hameedi'],
        ['Nafisa Ahmed', 'Laura Biodrowski'],
        ['Salman Al Fazri', 'Katie Yelenic'],
        ['Nahian Sajjad', 'Katie Yelenic'],
        ['Shumaia Bintee Musa', 'Rezwan Khandaker'],
        ['Tasnia Islam', 'Rolf Parrenas'],
        ['Syed Amir Haider Ayan', 'Fayaz Amin'],
        ['Jannatun Nur Anamika', 'Habibur Rahman'],
        ['Rubaiya Raisa', 'Habibur Rahman'],
        ['MD. JAHID HASAN SAKIB', 'Rolf Parrenas'],
        ['Kazi Mahbubur Rahman', 'Olena Kravchuk'],
        ['Anusha Simran Zahid', 'Min Filban'],
        ['Shantanu Haque', 'Rolf Parrenas'],
        ['Atickullah Khan Fahim', 'Tony Ahmed'],
        ['Tabassoom Rahman', 'Tony Ahmed'],
        ['MD. ROKON', 'Tony Ahmed'],
        ['Md. Rayhan Ali', 'Tony Ahmed'],
        ['Md Shahriar Azam Khan', 'Tony Ahmed'],
        ['Kazi Md Istiyak Hossain', 'Tony Ahmed'],
        ['Jaber Hasan', 'Tony Ahmed'],
        ['Moinul Islam', 'Tony Ahmed'],
        ['MD. ASHRAFUL HOSSAIN ALIF', 'Tony Ahmed'],
        ['Sharmin Sultana Shampa', 'Tony Ahmed'],
        ['MD. ARAFAT HOSSAIN NIPU', 'Tony Ahmed'],
        ['MD. SAYEEDUZZAMAN', 'Tony Ahmed'],
        ['Touhida Alam Khan Toushi', 'Janelly Ysabel-Fernandez'],
        ['Amina Islam', 'Zarina'],
        ['Naurin Ahmed', 'Fayaz Amin'],
    ];

    public function run(EmployeeLifecycleService $lifecycleService): void
    {
        $actorUserId = (int) (DB::table('users')->orderBy('id')->value('id') ?? 1);
        $usEntity = DB::table('legal_entities')->where('code', 'LE-NSG-US')->first()
            ?? DB::table('legal_entities')->orderBy('id')->first();
        $usBranchId = (int) (DB::table('branches')->where('legal_entity_id', $usEntity->id)->value('id') ?? 1);
        $opsDeptId = (int) (DB::table('departments')->where('code', 'CLIENT-OPS')->value('id')
            ?? DB::table('departments')->whereNull('deleted_at')->value('id'));
        $ftTypeId = (int) (DB::table('employment_types')->where('code', 'full_time')->value('id') ?? 1);

        $mgrPositionId = (int) (DB::table('job_positions')
            ->where('legal_entity_id', $usEntity->id)
            ->whereRaw('LOWER(title) = ?', ['manager'])
            ->value('id')
            ?? DB::table('job_positions')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'legal_entity_id' => (int) $usEntity->id,
                'department_id' => $opsDeptId,
                'code' => 'POS-MGR-' . strtoupper(Str::random(4)),
                'title' => 'Manager',
                'headcount_limit' => 200,
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]));

        // Build normalized name -> employment_id index of all existing employees
        $empByName = $this->buildEmployeeNameIndex();
        $assignedCount = 0;
        $createdManagers = 0;
        $unmatched = [];

        DB::transaction(function () use (
            $lifecycleService,
            $actorUserId,
            $usEntity,
            $usBranchId,
            $opsDeptId,
            $ftTypeId,
            $mgrPositionId,
            &$empByName,
            &$assignedCount,
            &$createdManagers,
            &$unmatched
        ): void {
            foreach (self::EMPLOYEE_MANAGER_PAIRS as [$rawEmpName, $rawMgrString]) {
                $empId = $this->resolveEmployeeId($rawEmpName, $empByName);
                if ($empId === null) {
                    $unmatched[] = "Employee not found: {$rawEmpName}";
                    continue;
                }

                $assignment = DB::table('employee_assignments')
                    ->where('employment_id', $empId)
                    ->where('is_primary', true)
                    ->whereNull('effective_to')
                    ->first();

                if ($assignment === null) {
                    $unmatched[] = "Active assignment missing for: {$rawEmpName}";
                    continue;
                }

                $managerNames = $this->splitManagerNames($rawMgrString);
                foreach ($managerNames as $idx => $singleMgrName) {
                    $mgrEmpId = $this->resolveOrCreateManagerEmployment(
                        $singleMgrName,
                        $empByName,
                        $lifecycleService,
                        $actorUserId,
                        (int) $usEntity->id,
                        $usBranchId,
                        $opsDeptId,
                        $ftTypeId,
                        $mgrPositionId,
                        $createdManagers
                    );

                    if ($mgrEmpId === null) {
                        $unmatched[] = "Manager could not be resolved: {$singleMgrName} (for {$rawEmpName})";
                        continue;
                    }

                    $reportingType = $idx === 0 ? 'primary' : 'dotted_line';
                    $effectiveFrom = (string) ($assignment->effective_from ?? now('UTC')->toDateString());
                    $now = now('UTC');

                    DB::table('assignment_managers')->updateOrInsert(
                        [
                            'employee_assignment_id' => (int) $assignment->id,
                            'manager_employment_id' => $mgrEmpId,
                            'reporting_type' => $reportingType,
                        ],
                        [
                            'effective_from' => $effectiveFrom,
                            'effective_to' => null,
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );

                    $this->ensureManagerRole($mgrEmpId);
                    $assignedCount++;
                }
            }
        });

        $this->command?->info("Manager import complete: {$assignedCount} reporting line(s) linked, {$createdManagers} US/Group manager profile(s) created.");
        foreach ($unmatched as $warn) {
            $this->command?->warn($warn);
        }
    }

    /**
     * @return array<string, int>
     */
    private function buildEmployeeNameIndex(): array
    {
        $rows = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->whereNull('employments.deleted_at')
            ->select(['employments.id', 'persons.first_name', 'persons.last_name'])
            ->get();

        $index = [];
        foreach ($rows as $row) {
            $full = trim($row->first_name . ' ' . ($row->last_name ?? ''));
            $norm = $this->normalizeName($full);
            $index[$norm] = (int) $row->id;
        }

        return $index;
    }

    /**
     * @param array<string, int> $empByName
     */
    private function resolveEmployeeId(string $rawName, array $empByName): ?int
    {
        $norm = $this->normalizeName($rawName);
        if (isset($empByName[$norm])) {
            return $empByName[$norm];
        }

        // Handle "CHY MD ZABER AL NAHIAN" -> "Zaber Al Nahian"
        if (str_contains($norm, 'zaber al nahian') && isset($empByName['zaber al nahian'])) {
            return $empByName['zaber al nahian'];
        }

        // Suffix/token match fallback
        foreach ($empByName as $existingNorm => $id) {
            if (str_ends_with($existingNorm, $norm) || str_ends_with($norm, $existingNorm)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Split strings like "Rob and Amanda Van Gorder" or "Laurie Sills & Katie Yelenic".
     *
     * @return array<int, string>
     */
    private function splitManagerNames(string $raw): array
    {
        $trimmed = trim($raw);
        if (strcasecmp($trimmed, 'Rob and Amanda Van Gorder') === 0) {
            return ['Robert Van Gorder', 'Amanda Van Gorder'];
        }

        $parts = preg_split('/\s+(?:and|&)\s+/i', $trimmed) ?: [$trimmed];

        return array_values(array_filter(array_map('trim', $parts), static fn(string $s): bool => $s !== ''));
    }

    /**
     * @param array<string, int> $empByName
     */
    private function resolveOrCreateManagerEmployment(
        string $rawMgrName,
        array &$empByName,
        EmployeeLifecycleService $lifecycleService,
        int $actorUserId,
        int $usEntityId,
        int $usBranchId,
        int $opsDeptId,
        int $ftTypeId,
        int $mgrPositionId,
        int &$createdManagers
    ): ?int {
        $norm = $this->normalizeName($rawMgrName);

        // 1. Check internal BD aliases first (Shakil Ahmed, Tahiya Tun, Fayaz Amin, Habibur Rahman)
        if (isset(self::INTERNAL_MANAGER_ALIASES[$norm])) {
            $targetNorm = self::INTERNAL_MANAGER_ALIASES[$norm];
            if (isset($empByName[$targetNorm])) {
                return $empByName[$targetNorm];
            }
        }

        // 2. Check existing employments by normalized name
        if (isset($empByName[$norm])) {
            return $empByName[$norm];
        }

        // 3. Look up in MANAGER_DIRECTORY
        $dirEntry = self::MANAGER_DIRECTORY[$norm] ?? null;
        if ($dirEntry === null) {
            return null;
        }

        $canonicalNorm = $this->normalizeName($dirEntry['name']);
        if (isset($empByName[$canonicalNorm])) {
            return $empByName[$canonicalNorm];
        }

        // 4. Check if user already exists by work email
        $existingUser = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [strtolower($dirEntry['email'])])
            ->first();

        if ($existingUser !== null && $existingUser->person_id !== null) {
            $existingEmpId = DB::table('employments')
                ->where('person_id', (int) $existingUser->person_id)
                ->whereNull('deleted_at')
                ->value('id');
            if ($existingEmpId !== null) {
                $empByName[$canonicalNorm] = (int) $existingEmpId;
                $empByName[$norm] = (int) $existingEmpId;

                return (int) $existingEmpId;
            }
        }

        // 5. Create US/Group Manager Employment profile cleanly
        $nameParts = preg_split('/\s+/', trim($dirEntry['name'])) ?: [$dirEntry['name']];
        $firstName = array_shift($nameParts) ?? $dirEntry['name'];
        $lastName = $nameParts !== [] ? implode(' ', $nameParts) : null;

        $empNumber = $this->nextSequentialEmployeeNumber();
        $employment = $lifecycleService->hireEmployee([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'work_email' => strtolower($dirEntry['email']),
            'create_user_account' => true,
            'is_manager' => true,
            'legal_entity_id' => $usEntityId,
            'employee_number' => $empNumber,
            'employment_type_id' => $ftTypeId,
            'hire_date' => '2025-01-01',
            'branch_id' => $usBranchId,
            'department_id' => $opsDeptId,
            'job_position_id' => $mgrPositionId,
        ], $actorUserId);

        $empByName[$canonicalNorm] = (int) $employment->id;
        $empByName[$norm] = (int) $employment->id;
        $createdManagers++;

        return (int) $employment->id;
    }

    private function nextSequentialEmployeeNumber(): string
    {
        $maxNumeric = (int) (DB::table('employments')
            ->whereRaw("employee_number REGEXP '^[0-9]+$'")
            ->selectRaw('MAX(CAST(employee_number AS UNSIGNED)) AS max_no')
            ->value('max_no') ?? 100117);

        return (string) max(100118, $maxNumeric + 1);
    }

    private function ensureManagerRole(int $managerEmploymentId): void
    {
        $personId = DB::table('employments')->where('id', $managerEmploymentId)->value('person_id');
        if ($personId === null) {
            return;
        }
        $userId = DB::table('users')->where('person_id', (int) $personId)->value('id');
        $mgrRoleId = DB::table('roles')->where('code', 'manager')->value('id');

        if ($userId !== null && $mgrRoleId !== null) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => (int) $userId, 'role_id' => (int) $mgrRoleId],
                ['created_at' => now('UTC'), 'updated_at' => now('UTC')]
            );
        }
    }

    private function normalizeName(string $name): string
    {
        $clean = strtolower(trim($name));
        $clean = str_replace('.', '', $clean);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }
}
