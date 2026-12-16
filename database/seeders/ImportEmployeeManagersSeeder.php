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
     * Exact 115 rows from "Noor Offshore Employee Tracker.xlsx" (Sheet: Bangladesh).
     * Format: [Full Name, Employee Email, Job Title, Manager Name, Canonical Manager Email]
     *
     * @var array<int, array{0:string,1:string,2:string,3:string,4:string}>
     */
    private const TRACKER_ROWS = [
        ['Abdulla Al Nahian Chowdhury', 'nchowdhury@ghghomecare.com', 'HR Recruiter & Onboarding Specialist', 'Robert Van Gorder', 'robert@ghghomecare.com'],
        ['Aiatul Al-Amin Ador', 'aador@noorstaffing.com', 'Junior Systems Administrator', 'Christopher Maldonado', 'cmaldonado@noorstaffing.com'],
        ['Akib Jabed', 'ajabed@noorstaffinggroup.com', 'Sr. Client Success Coordinator', 'Katie Yelenic', 'kyelenic@noorstaffinggroup.com'],
        ['Anik Saha', 'asaha@noorstaffing.com', 'Recruiter', 'Daniel Nadruz', 'daniel.nadruz@noorstaffing.com'],
        ['Aryana Anuva Zahid', 'azahid@noorstaffinggroup.com', 'Recruiter', 'Katie Yelenic', 'kyelenic@noorstaffinggroup.com'],
        ['Ashraful Alam Shihab', 'ashihab@noorstaffing.com', 'Senior Desktop and Product Support Specialist', 'Christopher Maldonado', 'cmaldonado@noorstaffing.com'],
        ['Asrafia MIm', 'amim@noorstaffing.com', 'Payroll Coordinator', 'Nadim Rubayet', 'nrubayet@noorstaffing.com'],
        ['ZABER AL NAHIAN', 'zaber@noorinc.com', '', 'Meagan Watson', 'meagan@noorinc.com'],
        ['Shantanu Haque', 'shaque@noorstaffing.com', 'Travel Healthcare Recruiter', 'Rolf Parrenas', 'rparrenas@noorstaffing.com'],
        ['Efaz Iftida', 'eiftida@noorstaffing.com', 'Recruiter', 'Katie Burkhardt', 'kburkhardt@noorinc.com'],
        ['Fahad Abu Saeed', 'fsaeed@choiceco.com', 'Recruiter', 'Milagros Gonzalez-Torres', 'mgonzalez-torres@choiceco.com'],
        ['Fahim Mahmud', 'fmahmud@noorstaffinggroup.com', 'Client Success Coordinator', 'Laurie Sills', 'lsills@noorstaffinggroup.com'],
        ['Farhan Alam Ashik', 'fashik@choiceco.com', 'Payroll Coordinator', 'Nahin Zaman', 'nzaman@choiceco.com'],
        ['Faria Khanam', 'fkhanam@noorstaffing.com', 'Benefits Coordinator', 'Pui Chiu', 'pchiu@noorstaffing.com'],
        ['Fariha Tasnim Efa', 'ftasnim@noorstaffing.com', 'Recruiter', 'Joshua Albucker', 'jalbucker@noorstaffing.com'],
        ['Fatema Jahan Lubna', 'klubna@noorstaffing.com', 'Compliance Assistant', 'Caleb Lewis', 'clewis@noorstaffing.com'],
        ['Fatin Mallick', 'fmallick@noorstaffing.com', 'Sr. Travel Healthcare Recruiter', 'Rafsan Ehsan', 'rehsan@noorstaffing.com'],
        ['FAYAZ BIN AMIN', 'famin@noorstaffing.com', 'Accounts Receivable Manager & Finance Coordinator', 'Deris Sefa', 'dsefa@noorstaffing.com'],
        ['G M TOUFIQUR RAHMAN', 'toufiqur.rahman@noorstaffing.com', 'Internal Auditor', 'Caleb Lewis', 'clewis@noorstaffing.com'],
        ['Habibur Rahman', 'habibur@globalhealthcaregroup.com', 'Senior Allied Health Recruiter', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['Hazera Tasnim Dana', 'htasnim@noorstaffing.com', 'Payroll Administrator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Hero Clement Gomes', 'hgomes@noorstaffing.com', 'Senior Accountant', 'Shakil Ahmed', 'sahmed@noorstaffing.com'],
        ['Irfat Zaman Nafees', 'inafees@noorstaffing.com', 'Billing Coordinator', 'Syed Sadly', 'ssadly@noorstaffing.com'],
        ['Irin Sultana Meem', 'isultana@globalhealthcaregroup.com', 'Compliance Coordinator', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['Jannatun Nur Anamika', 'janamika@globalhealthcaregroup.com', 'Travel Healthcare Recruiter', 'Habibur Rahman', 'habibur@globalhealthcaregroup.com'],
        ['Johir Rayhan Bhuiyan', 'jrayhan@globalhealthcaregroup.com', 'Compliance Specialist', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['JUAIRYA ASHGER KHAN', 'zkhan@choiceco.com', 'Scheduler', 'Howard Chesloff', 'hchesloff@choiceco.com'],
        ['K. M Shariar Khan', 'skhan@noorstaffing.com', 'Senior Manager Payroll & Billing', 'Rezwan Khandaker', 'rezwan@noorstaffing.com'],
        ['Kaniz Fatema', 'kpranty@choiceco.com', 'Payroll Coordinator', 'Nahin Zaman', 'nzaman@choiceco.com'],
        ['Karishma Farhina', 'kfarhina@noorstaffing.com', 'Junior Product Support Specialist', 'Christopher Maldonado', 'cmaldonado@noorstaffing.com'],
        ['Kazi Ayman Alam', 'kalam@noorstaffing.com', 'Payroll and Commissions Admin', 'Rezwan Khandaker', 'rezwan@noorstaffing.com'],
        ['Khandoker Reazul Alam', 'ralam@choiceco.com', 'Payroll Specialist', 'Nahin Zaman', 'nzaman@choiceco.com'],
        ['Mahadi Hasan', 'mhasan@noorstaffing.com', 'Compliance Specialist', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['Mansura Akter', 'makter@noorstaffing.com', 'Payroll Coordinator', 'Nafisun Srabony', 'nsrabony@noorstaffing.com'],
        ['MD ALIF MAHABUB', 'amahabub@noorstaffing.com', 'Operations & Administrative Supervisor', 'Paul Cisar', 'pcisar@noorstaffing.com'],
        ['Md Nawshad Chowdhury', 'nchowdhury@noorstaffing.com', 'Compliance Coordinator', 'Rolf Parrenas', 'rparrenas@noorstaffing.com'],
        ['Md Rafi Bhuiyan', 'rbhuiyan@noorstaffing.com', 'Payroll & Billing Coordinator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['MD SAIED AL HASSAN BHUIYAN', 'sbhuiyan@choiceco.com', 'Payroll Coordinator', 'Nahin Zaman', 'nzaman@choiceco.com'],
        ['MD SHAKIL AHMED', 'sahmed@noorstaffing.com', 'AP & Accounting Manager', 'Zarina Assaubayeva', 'zarina@noorinc.com'],
        ['MD. Ahnaf Sahriar Safin', 'asahriar@restorativehealth.com', 'Payroll Specialist', 'Olena Kravchuk', 'okravchuk@noorstaffing.com'],
        ['MD. NAHID SHARIF', 'nsharif@noorstaffing.com', 'Payroll & Commissions Lead', 'Rezwan Khandaker', 'rezwan@noorstaffing.com'],
        ['Md. Rafsan Ehsan', 'rehsan@noorstaffing.com', 'Recruiting Manager', 'Joshua Albucker', 'jalbucker@noorstaffing.com'],
        ['Md. Rezwan Kabir', 'rkabir@noorstaffing.com', 'Business Operations Coordinator', 'Pui Chiu', 'pchiu@noorstaffing.com'],
        ['Md. Shariful Islam', 'sislam@noorstaffing.com', 'Payroll Coordinator', 'Nafisun Srabony', 'nsrabony@noorstaffing.com'],
        ['Md. Tanveer Ahsan', 'tahsan@noorstaffing.com', 'Payroll Coordinator', 'Nadim Rubayet', 'nrubayet@noorstaffing.com'],
        ['Md. Wasim Reza', 'wreza@noorstaffing.com', 'Payroll Coordinator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Mehrab Hossain', 'Mhossain@noorstaffinggroup.com', 'HR Coordinator', 'Caleb Lewis', 'clewis@noorstaffing.com'],
        ['Minarul Islam', 'mislam@noorstaffing.com', 'VP, BD Operations', 'Carlos Rodriguez', 'crodriguez@noorstaffing.com'],
        ['Mohammad Shamsul Arefin', 'marefin@noorstaffing.com', 'Senior Accountant', 'Zarina Assaubayeva', 'zarina@noorinc.com'],
        ['Mohsin Ahmed', 'mohsin.ahmed@noorstaffing.com', 'Payroll Coordinator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Most. Nishat Zarin Haque', 'nzarin@noorstaffinggroup.com', 'Recruiter', 'Katie Yelenic', 'kyelenic@noorstaffinggroup.com'],
        ['Mst. Zarin Tasnim', 'ztasnim@restorativehealth.com', 'Scheduler', 'Olena Kravchuk', 'okravchuk@noorstaffing.com'],
        ['Muhaimanul Hoque Fahad', 'fhoque@choiceco.com', 'Recruiter', 'James Champlin', 'jchamplin@choiceco.com'],
        ['Muhammad Alamgir Hossen', 'ahossen@noorstaffing.com', 'BD Office Admin', 'Shakil Ahmed', 'sahmed@noorstaffing.com'],
        ['Munabbir Ahmmed Ayan', 'Mayan@noorstaffing.com', 'Payroll Coordinator', 'Nadim Rubayet', 'nrubayet@noorstaffing.com'],
        ['Nadim Anjum Rubayet', 'nrubayet@noorstaffing.com', 'Senior Manager - Payroll & Billing', 'Abdul Hameedi', 'abdul@noorinc.com'],
        ['Nafisa Ahmed', 'nahmed@globalhealthcaregroup.com', 'Operations and Recruiting Support Coordinator.', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['NAFISUN NAHAR SRABONY', 'nsrabony@noorstaffing.com', 'Senior Manager, Payroll & Billing', 'Abdul Hameedi', 'abdul@noorinc.com'],
        ['Naharin Sorwat Lamia', 'nlamia@noorstaffing.com', 'Senior Recruiter/Account Manager', 'Min Filban', 'mfilban@noorstaffing.com'],
        ['Nahian Sajjad', 'nsajjad@noorstaffing.com', 'Client Success Coordinator', 'Katie Yelenic', 'kyelenic@noorstaffinggroup.com'],
        ['Nahin Ibn Zaman', 'nzaman@choiceco.com', 'Senior Manager, Level II - Payroll & Billing', 'Abdul Hameedi', 'abdul@noorinc.com'],
        ['Nazmin Akther', 'nakther@noorstaffing.com', 'Administrative Assistant', 'Lindsey Cortes', 'legan@noorstaffing.com'],
        ['Noor Shahriar Bin Islam', 'shahriar@noorstaffing.com', 'Recruiter', 'Joshua Albucker', 'jalbucker@noorstaffing.com'],
        ['Raha Mony', 'rmony@noorstaffing.com', 'Accounts Receivable Supervisor', 'Olena Kravchuk', 'okravchuk@noorstaffing.com'],
        ['Riyad Patwary', 'rpatwary@noorstaffing.com', 'Payroll Coordinator', 'Nadim Rubayet', 'nrubayet@noorstaffing.com'],
        ['Rubaiya Raisa', 'rraisa@globalhealthcaregroup.com', 'Travel Healthcare Recruiter', 'Habibur Rahman', 'habibur@globalhealthcaregroup.com'],
        ['Rubaiyat Nayeem Hasan', 'rhasan@noorstaffing.com', 'Payroll Coordinator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Safkat-ul Islam Saif', 'ssaif@noorstaffing.com', 'Recruiter', 'Daniel Nadruz', 'daniel.nadruz@noorstaffing.com'],
        ['SAMANTA ISLAM SUMONA', 'ssumona@restorativehealth.com', 'Senior Therapy Coordinator', 'Heubert Rivera', 'hrivera@choiceco.com'],
        ['Sefat E Rasul', 'srasul@noorstaffing.com', 'AR & Cash Application Specialist', 'Tahiya Tun Noor', 'ttun@noorstaffing.com'],
        ['Shagufa Jamin', 'sjamin@noorstaffinggroup.com', 'Recruiter', 'Laurie Sills', 'lsills@noorstaffinggroup.com'],
        ['Shamim Ali Mullick', 'sali@noorstaffinggroup.com', 'Client Success Coordinator', 'Laurie Sills', 'lsills@noorstaffinggroup.com'],
        ['Shamima Aktar Shanta', 'sshanta@noorstaffing.com', 'Payroll Coordinator', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Sheikh Saif Ahmed', 'saif.ahmed@noorstaffing.com', 'Onboarding Specialist', 'Min Filban', 'mfilban@noorstaffing.com'],
        ['Sheuli Akter', 'sakter@noorstaffing.com', 'Payroll Coordinator', 'Nafisun Srabony', 'nsrabony@noorstaffing.com'],
        ['Shumaia Bintee Musa', 'smusa@noorstaffing.com', 'Payroll & Billing Coordinator', 'Rezwan Khandaker', 'rezwan@noorstaffing.com'],
        ['Sohel Rana', 'srana@noorstaffinggroup.com', "Worker's Compensation Coordinator", 'Syed Elahi', 'selahi@noorstaffinggroup.com'],
        ['Sumaiya Jannat', 'sjannat@ghghomecare.com', 'HR Recruiter & Onboarding Specialist', 'Robert Van Gorder', 'robert@ghghomecare.com'],
        ['Sumaya Tabassum Fida', 'stabassum@noorstaffinggroup.com', 'Client Success Coordinator', 'John Schuller', 'jschuller@noorstaffinggroup.com'],
        ['Syed Amir Haider Ayan', 'sayan@noorstaffing.com', 'Accounts Receivable Specialist', 'Fayaz Amin', 'famin@noorstaffing.com'],
        ['Syed Ayman Rahman', 'srahman@noorstaffing.com', 'AP Analyst', 'Shakil Ahmed', 'sahmed@noorstaffing.com'],
        ['Syed Rakib Elahi', 'selahi@noorstaffinggroup.com', "Worker's Compensation Coordinator", 'David Giampietro', 'dgiampietro@noorstaffing.com'],
        ['Tahira Tanjin Nahar', 'ttrisha@ghghomecare.com', 'HR Recruiter & Onboarding Specialist', 'Robert Van Gorder', 'robert@ghghomecare.com'],
        ['Tahiya Tun Noor', 'ttun@noorstaffing.com', 'Payroll & Accounts Receivable Specialist', 'Deris Sefa', 'dsefa@noorstaffing.com'],
        ['Tahmida Siddiqua', 'tsiddiqua@noorstaffing.com', 'Payroll & Recruiting Support', 'Shariar Khan', 'skhan@noorstaffing.com'],
        ['Tamanna Islam', 'tamanna.islam@noorstaffing.com', 'Recruiter', 'Lindsey Cortes', 'legan@noorstaffing.com'],
        ['TAMANNA TARIN PRAPTI', 'tprapty@noorstaffinggroup.com', 'Recruiter', 'Laurie Sills', 'lsills@noorstaffinggroup.com'],
        ['Tanjima Hoque', 'thoque@ghghomecare.com', 'Lead Recruiter', 'Robert Van Gorder', 'robert@ghghomecare.com'],
        ['Tanjima Musharrot', 'tmusharrot@noorstaffing.com', 'Compliance Manager', 'Laura Biodrowski', 'laura@globalhealthcaregroup.com'],
        ['Tanjina Islam', 'tasnia@noorstaffing.com', 'Compliance Coordinator', 'Rafsan Ehsan', 'rehsan@noorstaffing.com'],
        ['Tasfia Tamanna', 'ttamanna@restorativehealth.com', 'Accounts Receivable Specialist', 'Olena Kravchuk', 'okravchuk@noorstaffing.com'],
        ['Tasmiha Islam', 'tislam@noorstaffing.com', 'HR Assistant', 'Pui Chiu', 'pchiu@noorstaffing.com'],
        ['Tasnia Tabassum', 'ttabassum@noorstaffing.com', 'Payroll Coordinator', 'Nadim Rubayet', 'nrubayet@noorstaffing.com'],
        ['Tasnim Ahmed Jarin', 'tjarin@noorstaffing.com', 'Recruiter', 'Laurie Sills', 'lsills@noorstaffinggroup.com'],
        ['Ummey Tangim Esha', 'etangim@noorstaffing.com', 'Recruiter', 'Min Filban', 'mfilban@noorstaffing.com'],
        ['Wasilur Rahman Nafis', 'wnafis@noorstaffing.com', 'Compliance Assistant', 'Caleb Lewis', 'clewis@noorstaffing.com'],
        ['Kazi Mahbubur Rahman', 'krahman@noorstaffing.com', 'Accounts Receivable Specialist', 'Olena Kravchuk', 'okravchuk@noorstaffing.com'],
        ['Jahid Hasan Sakib', 'jsakib@noorstaffing.com', 'Compliance Coordinator', 'Rafsan Ehsan', 'rehsan@noorstaffing.com'],
        ['Md. Rayhan Ali', 'rali@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Jaber Hasan', 'jhasan@noorstaffing.com', 'Junior Developer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Md Ashraful Hossain Alif', 'aalif@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Tabassoom Rahman', 'tabassoom.rahman@noorstaffing.com', 'Junior Developer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Md Sayeeduzzaman', 'sayeeduzzaman@noorstaffing.com', 'Mobile Apps Developer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Kazi Md Istiyak Hossain', 'khossain@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Shahriar Azam Khan', 'shahriar.khan@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Arafat Hossain', 'ahossain@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Md. Rokon', 'rokon@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Sharmin Sultana Shampa', 'sshampa@noorstaffing.com', 'Junior Developer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Moinul Islam', 'moinul.islam@noorstaffing.com', 'Junior Developer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Atickullah Khan Fahim', 'afahim@noorstaffing.com', 'Software Engineer', 'Tony Ahmed', 'tahmed@noorstaffing.com'],
        ['Amina Islam', 'amina.islam@noorstaffing.com', 'AP & Accounting Specialist', 'Zarina Assaubayeva', 'zarina@noorinc.com'],
        ['Naurin Ahmed', 'naurin.ahmed@noorstaffing.com', 'Accounts Receivable Specialist', 'Fayaz Amin', 'famin@noorstaffing.com'],
        ['Khairoon Nahar Tahin', 'ktahin@noorstaffing.com', 'Business Operations Coordinator', 'Pui Chiu', 'pui@noorstaffing.com'],
        ['Abdullaha Al Mushfique Reza', 'areza@diversity-services.com', 'Recruiting & Candidate Support Specialist', 'Janelly Ysabel-Fernandez', 'janelly@diversity-services.com'],
        ['Abu Hena Mostofa', 'amostofa@flatrate.com', 'Billing & Payroll Specialist', 'Raymonda Mettry', 'raymonda.mettry@noorstaffinggroup.com'],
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

        // Build lookup indexes by email and normalized full name
        $empByEmail = [];
        $empByName = [];

        $existingRows = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->leftJoin('users', 'users.person_id', '=', 'persons.id')
            ->whereNull('employments.deleted_at')
            ->select(['employments.id', 'persons.first_name', 'persons.last_name', 'users.email'])
            ->get();

        foreach ($existingRows as $r) {
            $empId = (int) $r->id;
            if (! empty($r->email)) {
                $empByEmail[strtolower(trim((string) $r->email))] = $empId;
            }
            $norm = $this->normalizeName(trim($r->first_name . ' ' . ($r->last_name ?? '')));
            if ($norm !== '') {
                $empByName[$norm] = $empId;
            }
        }

        // Canonicalize manager email aliases
        $normalizeMgrEmail = static function (string $email): string {
            $e = strtolower(trim($email));
            if ($e === 'pui@noorstaffing.com') {
                return 'pchiu@noorstaffing.com';
            }
            if ($e === 'desafa@noorstaffing.com') {
                return 'dsefa@noorstaffing.com';
            }

            return $e;
        };

        $validManagerEmails = [];
        foreach (self::TRACKER_ROWS as [, , , , $rawMgrEmail]) {
            $validManagerEmails[$normalizeMgrEmail($rawMgrEmail)] = true;
        }

        $linkedCount = 0;
        $createdManagers = 0;
        $titlesUpdated = 0;
        $warnings = [];

        DB::transaction(function () use (
            $lifecycleService,
            $actorUserId,
            $usEntity,
            $usBranchId,
            $opsDeptId,
            $ftTypeId,
            $mgrPositionId,
            $normalizeMgrEmail,
            $validManagerEmails,
            &$empByEmail,
            &$empByName,
            &$linkedCount,
            &$createdManagers,
            &$titlesUpdated,
            &$warnings
        ): void {
            // 1. Clean up any stray US managers from earlier text import that are NOT in the Excel tracker
            $strayUsEmps = DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->leftJoin('users', 'users.person_id', '=', 'persons.id')
                ->where('employments.legal_entity_id', (int) $usEntity->id)
                ->where('employments.employee_number', '>=', '100118')
                ->select(['employments.id as emp_id', 'persons.id as person_id', 'users.id as user_id', 'users.email'])
                ->get();

            foreach ($strayUsEmps as $s) {
                $email = strtolower(trim((string) ($s->email ?? '')));
                if ($email === '' || ! isset($validManagerEmails[$email])) {
                    DB::table('assignment_managers')->where('manager_employment_id', (int) $s->emp_id)->delete();
                    DB::table('employee_assignments')->where('employment_id', (int) $s->emp_id)->delete();
                    DB::table('employment_numbers')->where('employment_id', (int) $s->emp_id)->delete();
                    DB::table('employee_status_history')->where('employment_id', (int) $s->emp_id)->delete();
                    DB::table('employments')->where('id', (int) $s->emp_id)->delete();
                    if ($s->user_id !== null) {
                        DB::table('user_roles')->where('user_id', (int) $s->user_id)->delete();
                        DB::table('users')->where('id', (int) $s->user_id)->delete();
                    }
                    if ($s->person_id !== null) {
                        DB::table('persons')->where('id', (int) $s->person_id)->delete();
                    }
                }
            }

            // 2. Clear existing reporting lines so only exact Excel reporting lines exist
            DB::table('assignment_managers')->delete();

            // 3. Process all 115 rows from Excel tracker
            foreach (self::TRACKER_ROWS as [$empName, $rawEmpEmail, $rawTitle, $mgrName, $rawMgrEmail]) {
                $empEmail = strtolower(trim($rawEmpEmail));
                $mgrEmail = $normalizeMgrEmail($rawMgrEmail);

                $empId = $empByEmail[$empEmail] ?? $this->resolveByName($empName, $empByName);
                if ($empId === null) {
                    $warnings[] = "Employee not found: {$empName} ({$empEmail})";
                    continue;
                }

                // Sync exact work email on User & Person Contact if needed
                $this->syncEmployeeEmail($empId, $empEmail);

                $assignment = DB::table('employee_assignments')
                    ->where('employment_id', $empId)
                    ->where('is_primary', true)
                    ->whereNull('effective_to')
                    ->first();

                if ($assignment === null) {
                    $warnings[] = "Active assignment missing for: {$empName}";
                    continue;
                }

                // Sync exact Job Title from Excel
                $title = trim($rawTitle);
                if ($title !== '') {
                    $posId = $this->findOrCreateJobPosition($title, (int) $assignment->legal_entity_id, (int) $assignment->department_id);
                    if ((int) $assignment->job_position_id !== $posId) {
                        DB::table('employee_assignments')->where('id', (int) $assignment->id)->update([
                            'job_position_id' => $posId,
                            'updated_at' => now('UTC'),
                        ]);
                        $titlesUpdated++;
                    }
                }

                // Resolve Manager (internal BD employee or external US/Group manager)
                $mgrEmpId = $empByEmail[$mgrEmail] ?? $this->resolveByName($mgrName, $empByName);
                if ($mgrEmpId === null) {
                    $nameParts = preg_split('/\s+/', trim($mgrName)) ?: [$mgrName];
                    $firstName = array_shift($nameParts) ?? $mgrName;
                    $lastName = $nameParts !== [] ? implode(' ', $nameParts) : null;

                    $createdEmp = $lifecycleService->hireEmployee([
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'work_email' => $mgrEmail,
                        'create_user_account' => true,
                        'is_manager' => true,
                        'legal_entity_id' => (int) $usEntity->id,
                        'employee_number' => $this->nextSequentialEmployeeNumber(),
                        'employment_type_id' => $ftTypeId,
                        'hire_date' => '2025-01-01',
                        'branch_id' => $usBranchId,
                        'department_id' => $opsDeptId,
                        'job_position_id' => $mgrPositionId,
                    ], $actorUserId);

                    $mgrEmpId = (int) $createdEmp->id;
                    $empByEmail[$mgrEmail] = $mgrEmpId;
                    $empByName[$this->normalizeName($mgrName)] = $mgrEmpId;
                    $createdManagers++;
                }

                if ($mgrEmpId === $empId) {
                    continue;
                }

                DB::table('assignment_managers')->insert([
                    'employee_assignment_id' => (int) $assignment->id,
                    'manager_employment_id' => $mgrEmpId,
                    'reporting_type' => 'primary',
                    'effective_from' => (string) ($assignment->effective_from ?? '2025-01-01'),
                    'effective_to' => null,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                $this->ensureManagerRole($mgrEmpId);
                $linkedCount++;
            }
        });

        $this->command?->info("Excel Tracker sync complete: {$linkedCount}/115 primary reporting lines linked, {$titlesUpdated} job titles synced, {$createdManagers} US/Group managers ensured.");
        foreach ($warnings as $w) {
            $this->command?->warn($w);
        }
    }

    /**
     * @param array<string, int> $empByName
     */
    private function resolveByName(string $rawName, array $empByName): ?int
    {
        $norm = $this->normalizeName($rawName);
        if (isset($empByName[$norm])) {
            return $empByName[$norm];
        }

        // Exact known spelling variants in the Excel tracker vs initial CSV
        $aliases = [
            'tanjina islam' => 'tasnia islam',
            'shahriar azam khan' => 'md shahriar azam khan',
            'arafat hossain' => 'md arafat hossain nipu',
            'jahid hasan sakib' => 'md jahid hasan sakib',
            'tamanna islam' => 'tamanna raisa islam',
            'shakil ahmed' => 'md shakil ahmed',
            'shariar khan' => 'k m shariar khan',
            'nadim rubayet' => 'nadim anjum rubayet',
            'nafisun srabony' => 'nafisun nahar srabony',
            'nahin zaman' => 'nahin ibn zaman',
            'rafsan ehsan' => 'md rafsan ehsan',
            'fayaz amin' => 'fayaz bin amin',
            'syed elahi' => 'syed rakib elahi',
        ];

        if (isset($aliases[$norm]) && isset($empByName[$aliases[$norm]])) {
            return $empByName[$aliases[$norm]];
        }

        foreach ($empByName as $existingNorm => $id) {
            if (str_ends_with($existingNorm, $norm) || str_ends_with($norm, $existingNorm)) {
                return $id;
            }
        }

        return null;
    }

    private function findOrCreateJobPosition(string $title, int $legalEntityId, int $departmentId): int
    {
        $existingId = DB::table('job_positions')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(title) = ?', [strtolower($title)])
            ->value('id');

        if ($existingId !== null) {
            return (int) $existingId;
        }

        return (int) DB::table('job_positions')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $legalEntityId,
            'department_id' => $departmentId,
            'code' => 'POS-' . strtoupper(Str::random(6)),
            'title' => $title,
            'headcount_limit' => 100,
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    private function syncEmployeeEmail(int $employmentId, string $email): void
    {
        $personId = DB::table('employments')->where('id', $employmentId)->value('person_id');
        if ($personId === null) {
            return;
        }

        $user = DB::table('users')->where('person_id', (int) $personId)->first();
        if ($user !== null && strtolower((string) $user->email) !== $email) {
            $emailInUse = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('id', '!=', (int) $user->id)
                ->exists();
            if (! $emailInUse) {
                DB::table('users')->where('id', (int) $user->id)->update([
                    'email' => $email,
                    'updated_at' => now('UTC'),
                ]);
            }
        }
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
