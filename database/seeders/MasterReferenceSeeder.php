<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MasterReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $now = now('UTC');

        // 1. Currencies (Section 20)
        $currencies = [
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2],
            ['code' => 'BDT', 'name' => 'Bangladeshi Taka', 'symbol' => '৳', 'decimal_places' => 2],
            ['code' => 'PHP', 'name' => 'Philippine Peso', 'symbol' => '₱', 'decimal_places' => 2],
            ['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'decimal_places' => 2],
            ['code' => 'PEN', 'name' => 'Peruvian Sol', 'symbol' => 'S/', 'decimal_places' => 2],
            ['code' => 'COP', 'name' => 'Colombian Peso', 'symbol' => '$', 'decimal_places' => 2],
        ];
        foreach ($currencies as $c) {
            DB::table('currencies')->updateOrInsert(['code' => $c['code']], array_merge($c, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        $currencyMap = DB::table('currencies')->pluck('id', 'code');

        // 2. Time Zones (Section 20)
        $timeZones = [
            ['iana_name' => 'UTC', 'display_name' => 'Coordinated Universal Time (UTC)', 'utc_offset' => '+00:00'],
            ['iana_name' => 'America/New_York', 'display_name' => 'Eastern Time (US & Canada)', 'utc_offset' => '-05:00'],
            ['iana_name' => 'America/Chicago', 'display_name' => 'Central Time (US & Canada)', 'utc_offset' => '-06:00'],
            ['iana_name' => 'America/Los_Angeles', 'display_name' => 'Pacific Time (US & Canada)', 'utc_offset' => '-08:00'],
            ['iana_name' => 'Asia/Dhaka', 'display_name' => 'Bangladesh Standard Time (Dhaka)', 'utc_offset' => '+06:00'],
            ['iana_name' => 'Asia/Manila', 'display_name' => 'Philippine Standard Time (Manila)', 'utc_offset' => '+08:00'],
            ['iana_name' => 'Asia/Kolkata', 'display_name' => 'India Standard Time (Kolkata)', 'utc_offset' => '+05:30'],
            ['iana_name' => 'America/Lima', 'display_name' => 'Peru Standard Time (Lima)', 'utc_offset' => '-05:00'],
            ['iana_name' => 'America/Bogota', 'display_name' => 'Colombia Standard Time (Bogota)', 'utc_offset' => '-05:00'],
        ];
        foreach ($timeZones as $tz) {
            DB::table('time_zones')->updateOrInsert(['iana_name' => $tz['iana_name']], array_merge($tz, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        // 3. Six Initial Countries (Section 20)
        $countries = [
            ['iso2' => 'US', 'iso3' => 'USA', 'name' => 'United States', 'phone_code' => '+1', 'default_currency_id' => $currencyMap['USD'], 'default_timezone' => 'America/New_York'],
            ['iso2' => 'BD', 'iso3' => 'BGD', 'name' => 'Bangladesh', 'phone_code' => '+880', 'default_currency_id' => $currencyMap['BDT'], 'default_timezone' => 'Asia/Dhaka'],
            ['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '+63', 'default_currency_id' => $currencyMap['PHP'], 'default_timezone' => 'Asia/Manila'],
            ['iso2' => 'IN', 'iso3' => 'IND', 'name' => 'India', 'phone_code' => '+91', 'default_currency_id' => $currencyMap['INR'], 'default_timezone' => 'Asia/Kolkata'],
            ['iso2' => 'PE', 'iso3' => 'PER', 'name' => 'Peru', 'phone_code' => '+51', 'default_currency_id' => $currencyMap['PEN'], 'default_timezone' => 'America/Lima'],
            ['iso2' => 'CO', 'iso3' => 'COL', 'name' => 'Colombia', 'phone_code' => '+57', 'default_currency_id' => $currencyMap['COP'], 'default_timezone' => 'America/Bogota'],
        ];
        foreach ($countries as $country) {
            DB::table('countries')->updateOrInsert(['iso2' => $country['iso2']], array_merge($country, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        $countryMap = DB::table('countries')->pluck('id', 'iso2');

        // 4. Identity Lookup Masters
        $identifierTypes = [
            ['country_id' => null, 'code' => 'passport', 'name' => 'Passport', 'is_sensitive' => true],
            ['country_id' => $countryMap['US'], 'code' => 'ssn_us', 'name' => 'Social Security Number (SSN)', 'is_sensitive' => true],
            ['country_id' => $countryMap['BD'], 'code' => 'nid_bd', 'name' => 'National ID (NID)', 'is_sensitive' => true],
            ['country_id' => $countryMap['BD'], 'code' => 'etin_bd', 'name' => 'e-TIN Certificate', 'is_sensitive' => true],
            ['country_id' => $countryMap['PH'], 'code' => 'philsys_ph', 'name' => 'PhilSys National ID', 'is_sensitive' => true],
            ['country_id' => $countryMap['IN'], 'code' => 'pan_in', 'name' => 'Permanent Account Number (PAN)', 'is_sensitive' => true],
            ['country_id' => $countryMap['IN'], 'code' => 'aadhaar_in', 'name' => 'Aadhaar Number', 'is_sensitive' => true],
            ['country_id' => $countryMap['PE'], 'code' => 'dni_pe', 'name' => 'Documento Nacional de Identidad (DNI)', 'is_sensitive' => true],
            ['country_id' => $countryMap['CO'], 'code' => 'cc_co', 'name' => 'Cédula de Ciudadanía (CC)', 'is_sensitive' => true],
        ];
        foreach ($identifierTypes as $it) {
            DB::table('identifier_types')->updateOrInsert(['code' => $it['code']], array_merge($it, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'work_email', 'name' => 'Work Email'],
            ['code' => 'personal_email', 'name' => 'Personal Email'],
            ['code' => 'mobile', 'name' => 'Mobile Phone'],
            ['code' => 'home_phone', 'name' => 'Home Phone'],
            ['code' => 'whatsapp', 'name' => 'WhatsApp'],
        ] as $ct) {
            DB::table('contact_types')->updateOrInsert(['code' => $ct['code']], array_merge($ct, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'present', 'name' => 'Present Address'],
            ['code' => 'permanent', 'name' => 'Permanent Address'],
            ['code' => 'mailing', 'name' => 'Mailing Address'],
            ['code' => 'tax_residence', 'name' => 'Tax Residence Address'],
        ] as $at) {
            DB::table('address_types')->updateOrInsert(['code' => $at['code']], array_merge($at, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'spouse', 'name' => 'Spouse'],
            ['code' => 'child', 'name' => 'Child'],
            ['code' => 'parent', 'name' => 'Parent'],
            ['code' => 'sibling', 'name' => 'Sibling'],
            ['code' => 'guardian', 'name' => 'Legal Guardian'],
            ['code' => 'other', 'name' => 'Other'],
        ] as $rel) {
            DB::table('relationships')->updateOrInsert(['code' => $rel['code']], array_merge($rel, ['created_at' => $now, 'updated_at' => $now]));
        }

        // 5. Employment & Lifecycle Masters
        foreach ([
            ['code' => 'full_time', 'name' => 'Full-Time'],
            ['code' => 'part_time', 'name' => 'Part-Time'],
            ['code' => 'contract', 'name' => 'Fixed-Term Contractor'],
            ['code' => 'consultant', 'name' => 'Independent Consultant'],
            ['code' => 'intern', 'name' => 'Intern / Trainee'],
        ] as $et) {
            DB::table('employment_types')->updateOrInsert(['code' => $et['code']], array_merge($et, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'active', 'name' => 'Active', 'is_active_workforce' => true],
            ['code' => 'probation', 'name' => 'Probation', 'is_active_workforce' => true],
            ['code' => 'on_leave', 'name' => 'On Leave', 'is_active_workforce' => true],
            ['code' => 'resigned', 'name' => 'Resigned', 'is_active_workforce' => false],
            ['code' => 'terminated', 'name' => 'Terminated', 'is_active_workforce' => false],
            ['code' => 'retired', 'name' => 'Retired', 'is_active_workforce' => false],
        ] as $es) {
            DB::table('employment_statuses')->updateOrInsert(['code' => $es['code']], array_merge($es, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'permanent', 'name' => 'Permanent Employment Agreement'],
            ['code' => 'fixed_term', 'name' => 'Fixed-Term Contract'],
            ['code' => 'probationary', 'name' => 'Probationary Appointment'],
            ['code' => 'consultancy', 'name' => 'Consultancy Agreement'],
        ] as $ct) {
            DB::table('contract_types')->updateOrInsert(['code' => $ct['code']], array_merge($ct, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'voluntary_resignation', 'name' => 'Voluntary Resignation', 'is_voluntary' => true, 'is_eligible_for_rehire' => true],
            ['code' => 'intercompany_transfer', 'name' => 'Intercompany Legal Entity Transfer', 'is_voluntary' => true, 'is_eligible_for_rehire' => true],
            ['code' => 'end_of_contract', 'name' => 'End of Fixed-Term Contract', 'is_voluntary' => false, 'is_eligible_for_rehire' => true],
            ['code' => 'redundancy', 'name' => 'Role Redundancy / Restructuring', 'is_voluntary' => false, 'is_eligible_for_rehire' => true],
            ['code' => 'performance', 'name' => 'Unsatisfactory Performance', 'is_voluntary' => false, 'is_eligible_for_rehire' => false],
            ['code' => 'misconduct', 'name' => 'Termination for Cause / Misconduct', 'is_voluntary' => false, 'is_eligible_for_rehire' => false],
        ] as $tr) {
            DB::table('termination_reasons')->updateOrInsert(['code' => $tr['code']], array_merge($tr, ['created_at' => $now, 'updated_at' => $now]));
        }

        // 6. Documents & Banking Masters
        foreach ([
            ['code' => 'personal', 'name' => 'Personal Identification'],
            ['code' => 'employment', 'name' => 'Employment & Contracts'],
            ['code' => 'immigration', 'name' => 'Visas & Work Permits'],
            ['code' => 'financial', 'name' => 'Tax & Financial'],
            ['code' => 'academic', 'name' => 'Education & Experience'],
        ] as $dc) {
            DB::table('document_categories')->updateOrInsert(['code' => $dc['code']], array_merge($dc, ['created_at' => $now, 'updated_at' => $now]));
        }

        $docCatMap = DB::table('document_categories')->pluck('id', 'code');

        foreach ([
            ['document_category_id' => $docCatMap['personal'], 'code' => 'passport', 'name' => 'Passport', 'has_expiry' => true, 'is_mandatory' => false, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['personal'], 'code' => 'national_id', 'name' => 'National ID / SSN / DNI / CC', 'has_expiry' => false, 'is_mandatory' => true, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['personal'], 'code' => 'driving_licence', 'name' => 'Driving Licence', 'has_expiry' => true, 'is_mandatory' => false, 'is_confidential' => false],
            ['document_category_id' => $docCatMap['employment'], 'code' => 'offer_letter', 'name' => 'Signed Offer Letter', 'has_expiry' => false, 'is_mandatory' => true, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['employment'], 'code' => 'employment_contract', 'name' => 'Employment Contract', 'has_expiry' => true, 'is_mandatory' => true, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['immigration'], 'code' => 'work_permit', 'name' => 'Work Permit / Visa', 'has_expiry' => true, 'is_mandatory' => false, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['financial'], 'code' => 'tax_document', 'name' => 'Tax Registration / Declaration', 'has_expiry' => false, 'is_mandatory' => true, 'is_confidential' => true],
            ['document_category_id' => $docCatMap['academic'], 'code' => 'cv_resume', 'name' => 'Curriculum Vitae (CV)', 'has_expiry' => false, 'is_mandatory' => true, 'is_confidential' => false],
            ['document_category_id' => $docCatMap['academic'], 'code' => 'educational_certificate', 'name' => 'Educational Certificate', 'has_expiry' => false, 'is_mandatory' => false, 'is_confidential' => false],
            ['document_category_id' => $docCatMap['academic'], 'code' => 'experience_letter', 'name' => 'Previous Experience Letter', 'has_expiry' => false, 'is_mandatory' => false, 'is_confidential' => false],
        ] as $dt) {
            DB::table('document_types')->updateOrInsert(['code' => $dt['code']], array_merge($dt, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'pending', 'name' => 'Pending Verification'],
            ['code' => 'verified', 'name' => 'Verified'],
            ['code' => 'rejected', 'name' => 'Rejected'],
            ['code' => 'expired', 'name' => 'Expired'],
        ] as $dvs) {
            DB::table('document_verification_statuses')->updateOrInsert(['code' => $dvs['code']], array_merge($dvs, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'savings', 'name' => 'Savings Account'],
            ['code' => 'checking', 'name' => 'Checking Account'],
            ['code' => 'current', 'name' => 'Current Account'],
            ['code' => 'payroll_card', 'name' => 'Payroll Card Account'],
        ] as $bat) {
            DB::table('bank_account_types')->updateOrInsert(['code' => $bat['code']], array_merge($bat, ['created_at' => $now, 'updated_at' => $now]));
        }

        // 7. Compensation, Payroll, Leave, Attendance, Recruitment & Expense Masters
        foreach ([
            ['code' => 'monthly', 'name' => 'Monthly', 'periods_per_year' => 12],
            ['code' => 'semi_monthly', 'name' => 'Semi-Monthly (15th & End of Month)', 'periods_per_year' => 24],
            ['code' => 'biweekly', 'name' => 'Bi-Weekly (Every 2 Weeks)', 'periods_per_year' => 26],
            ['code' => 'weekly', 'name' => 'Weekly', 'periods_per_year' => 52],
        ] as $pf) {
            DB::table('pay_frequencies')->updateOrInsert(['code' => $pf['code']], array_merge($pf, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'earning', 'name' => 'Earning'],
            ['code' => 'deduction', 'name' => 'Deduction'],
            ['code' => 'employer_contribution', 'name' => 'Employer Contribution'],
            ['code' => 'reimbursement', 'name' => 'Non-Taxable Reimbursement'],
        ] as $ct) {
            DB::table('component_types')->updateOrInsert(['code' => $ct['code']], array_merge($ct, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'fixed', 'name' => 'Fixed Amount'],
            ['code' => 'percentage_of_basic', 'name' => 'Percentage of Basic Salary'],
            ['code' => 'percentage_of_gross', 'name' => 'Percentage of Gross Salary'],
            ['code' => 'formula', 'name' => 'Custom Formula'],
            ['code' => 'attendance_based', 'name' => 'Attendance / Hourly Rate'],
        ] as $cm) {
            DB::table('calculation_methods')->updateOrInsert(['code' => $cm['code']], array_merge($cm, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'bonus', 'name' => 'Performance / Festival Bonus', 'effect' => 'addition', 'is_taxable' => true],
            ['code' => 'arrears', 'name' => 'Salary Arrears', 'effect' => 'addition', 'is_taxable' => true],
            ['code' => 'loan_deduction', 'name' => 'Loan / Advance Recovery', 'effect' => 'deduction', 'is_taxable' => false],
            ['code' => 'correction', 'name' => 'Payroll Adjustment / Correction', 'effect' => 'addition', 'is_taxable' => true],
        ] as $pat) {
            DB::table('payroll_adjustment_types')->updateOrInsert(['code' => $pat['code']], array_merge($pat, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'ach', 'name' => 'ACH / Local Direct Deposit'],
            ['code' => 'eft', 'name' => 'BEFTN / Local EFT'],
            ['code' => 'neft_rtgs', 'name' => 'NEFT / RTGS'],
            ['code' => 'wire', 'name' => 'International SWIFT Wire'],
            ['code' => 'external_provider', 'name' => 'External Payroll Provider Disbursement'],
        ] as $ppm) {
            DB::table('payroll_payment_methods')->updateOrInsert(['code' => $ppm['code']], array_merge($ppm, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['country_id' => null, 'code' => 'annual', 'name' => 'Annual / Earned Leave', 'is_paid' => true, 'requires_attachment' => false, 'allow_half_day' => true],
            ['country_id' => null, 'code' => 'sick', 'name' => 'Sick / Medical Leave', 'is_paid' => true, 'requires_attachment' => true, 'allow_half_day' => true],
            ['country_id' => null, 'code' => 'casual', 'name' => 'Casual Leave', 'is_paid' => true, 'requires_attachment' => false, 'allow_half_day' => true],
            ['country_id' => null, 'code' => 'unpaid', 'name' => 'Leave Without Pay (LWP)', 'is_paid' => false, 'requires_attachment' => false, 'allow_half_day' => true],
            ['country_id' => null, 'code' => 'maternity', 'name' => 'Maternity Leave', 'is_paid' => true, 'requires_attachment' => true, 'allow_half_day' => false],
            ['country_id' => null, 'code' => 'paternity', 'name' => 'Paternity Leave', 'is_paid' => true, 'requires_attachment' => true, 'allow_half_day' => false],
        ] as $lt) {
            DB::table('leave_types')->updateOrInsert(['country_id' => $lt['country_id'], 'code' => $lt['code']], array_merge($lt, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'web_portal', 'name' => 'Web Portal'],
            ['code' => 'mobile_pwa', 'name' => 'Mobile PWA'],
            ['code' => 'biometric_device', 'name' => 'Biometric / RFID Terminal'],
            ['code' => 'manual_entry', 'name' => 'HR Manual Entry'],
        ] as $as) {
            DB::table('attendance_sources')->updateOrInsert(['code' => $as['code']], array_merge($as, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'applied', 'name' => 'Applied', 'sort_order' => 1, 'is_terminal' => false],
            ['code' => 'screening', 'name' => 'HR Screening', 'sort_order' => 2, 'is_terminal' => false],
            ['code' => 'interview', 'name' => 'Technical / Panel Interview', 'sort_order' => 3, 'is_terminal' => false],
            ['code' => 'final_interview', 'name' => 'Final Leadership Interview', 'sort_order' => 4, 'is_terminal' => false],
            ['code' => 'offer', 'name' => 'Offer Extended', 'sort_order' => 5, 'is_terminal' => false],
            ['code' => 'hired', 'name' => 'Hired', 'sort_order' => 6, 'is_terminal' => true],
            ['code' => 'rejected', 'name' => 'Rejected', 'sort_order' => 7, 'is_terminal' => true],
        ] as $stage) {
            DB::table('application_stages')->updateOrInsert(['code' => $stage['code']], array_merge($stage, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'travel', 'name' => 'Business Travel & Flights', 'requires_receipt' => true],
            ['code' => 'accommodation', 'name' => 'Hotel & Lodging', 'requires_receipt' => true],
            ['code' => 'meals', 'name' => 'Meals & Per Diem', 'requires_receipt' => true],
            ['code' => 'medical', 'name' => 'Medical Reimbursement', 'requires_receipt' => true],
            ['code' => 'office_supplies', 'name' => 'Office & Equipment Supplies', 'requires_receipt' => true],
        ] as $ec) {
            DB::table('expense_categories')->updateOrInsert(['code' => $ec['code']], array_merge($ec, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]));
        }

        // 8. Core Bilingual Translations (English + Bangla)
        $translations = [
            ['locale' => 'en', 'group' => 'nav', 'key' => 'dashboard', 'value' => 'Dashboard'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'dashboard', 'value' => 'ড্যাশবোর্ড'],
            ['locale' => 'en', 'group' => 'nav', 'key' => 'employees', 'value' => 'Employees'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'employees', 'value' => 'কর্মচারীবৃন্দ'],
            ['locale' => 'en', 'group' => 'nav', 'key' => 'payroll', 'value' => 'Payroll & Compensation'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'payroll', 'value' => 'বেতন ও ভাতা'],
            ['locale' => 'en', 'group' => 'nav', 'key' => 'leave', 'value' => 'Leave & Attendance'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'leave', 'value' => 'ছুটি ও উপস্থিতি'],
            ['locale' => 'en', 'group' => 'nav', 'key' => 'organization', 'value' => 'Organization'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'organization', 'value' => 'প্রতিষ্ঠান কাঠামো'],
            ['locale' => 'en', 'group' => 'nav', 'key' => 'self_service', 'value' => 'Employee Self-Service'],
            ['locale' => 'bn', 'group' => 'nav', 'key' => 'self_service', 'value' => 'কর্মচারী স্ব-সেবা পোর্টাল'],
        ];
        foreach ($translations as $tr) {
            DB::table('translations')->updateOrInsert(
                ['locale' => $tr['locale'], 'group' => $tr['group'], 'key' => $tr['key']],
                ['value' => $tr['value'], 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
