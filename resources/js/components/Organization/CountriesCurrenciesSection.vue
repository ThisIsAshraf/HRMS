<script setup lang="ts">
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    currencies: Array<{
        id: number;
        code: string;
        name: string;
        symbol?: string;
    }>;
    paginatedCountries: Paginated<{
        id: number;
        iso2: string;
        iso3: string;
        name: string;
        phone_code: string;
        default_currency_id: number | null;
        default_timezone: string;
        currency_code: string | null;
    }>;
    paginatedCurrencies: Paginated<{
        id: number;
        code: string;
        name: string;
        symbol: string;
        decimal_places: number;
    }>;
}>();

const countryForm = useForm({
    iso2: "",
    iso3: "",
    name: "",
    phone_code: "",
    default_currency_id: props.currencies[0]?.id ?? "",
    default_timezone: "UTC",
});

const currencyForm = useForm({
    code: "",
    name: "",
    symbol: "$",
    decimal_places: 2,
});

const editingCountryId = ref<number | null>(null);
const editCountry = ref({
    iso2: "",
    iso3: "",
    name: "",
    phone_code: "",
    default_currency_id: "" as number | string,
    default_timezone: "UTC",
});

const editingCurrencyId = ref<number | null>(null);
const editCurrency = ref({ code: "", name: "", symbol: "", decimal_places: 2 });
</script>

<template>
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <!-- COUNTRIES CRUD + PAGINATION -->
        <Card class="xl:col-span-7">
            <CardHeader>
                <CardTitle class="text-base"
                    >Countries & Jurisdictions ({{
                        paginatedCountries.total
                    }})</CardTitle
                >
                <CardDescription
                    >Page {{ paginatedCountries.current_page }} of
                    {{ paginatedCountries.last_page }} · Dynamically powers
                    Legal Entities, Addresses, Tax & Holiday
                    rules.</CardDescription
                >
            </CardHeader>
            <CardContent class="space-y-4 text-xs">
                <form
                    class="grid grid-cols-2 sm:grid-cols-6 gap-2 border-b pb-4"
                    @submit.prevent="
                        countryForm.post('/organization/countries', {
                            onSuccess: () =>
                                countryForm.reset(
                                    'iso2',
                                    'iso3',
                                    'name',
                                    'phone_code',
                                ),
                        })
                    "
                >
                    <Input
                        v-model="countryForm.name"
                        placeholder="Country Name *"
                        class="col-span-2"
                        required
                    />
                    <Input
                        v-model="countryForm.iso2"
                        placeholder="ISO2 (AE)"
                        maxlength="2"
                        required
                    />
                    <Input
                        v-model="countryForm.iso3"
                        placeholder="ISO3 (ARE)"
                        maxlength="3"
                        required
                    />
                    <Input
                        v-model="countryForm.phone_code"
                        placeholder="+971"
                        required
                    />
                    <select
                        v-model="countryForm.default_currency_id"
                        class="rounded-md border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">No Currency</option>
                        <option
                            v-for="c in currencies"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.code }}
                        </option>
                    </select>
                    <Input
                        v-model="countryForm.default_timezone"
                        placeholder="Asia/Dubai"
                        class="col-span-2 sm:col-span-4"
                        required
                    />
                    <Button
                        type="submit"
                        size="sm"
                        class="col-span-2"
                        :disabled="countryForm.processing"
                        >Add Country</Button
                    >
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="border-b bg-slate-50 text-slate-600">
                            <tr>
                                <th class="p-2">ISO</th>
                                <th class="p-2">Country</th>
                                <th class="p-2">Dial</th>
                                <th class="p-2">Currency</th>
                                <th class="p-2">Timezone</th>
                                <th class="p-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="cn in paginatedCountries.data"
                                :key="cn.id"
                            >
                                <td class="p-2 font-mono font-semibold">
                                    <template v-if="editingCountryId === cn.id">
                                        <div class="flex gap-1">
                                            <Input
                                                v-model="editCountry.iso2"
                                                maxlength="2"
                                                class="h-7 w-11 text-xs"
                                            />
                                            <Input
                                                v-model="editCountry.iso3"
                                                maxlength="3"
                                                class="h-7 w-14 text-xs"
                                            />
                                        </div>
                                    </template>
                                    <span v-else
                                        >{{ cn.iso2 }} / {{ cn.iso3 }}</span
                                    >
                                </td>
                                <td class="p-2 font-medium">
                                    <Input
                                        v-if="editingCountryId === cn.id"
                                        v-model="editCountry.name"
                                        class="h-7 text-xs"
                                    />
                                    <span v-else>{{ cn.name }}</span>
                                </td>
                                <td class="p-2 font-mono">
                                    <Input
                                        v-if="editingCountryId === cn.id"
                                        v-model="editCountry.phone_code"
                                        class="h-7 w-16 text-xs"
                                    />
                                    <span v-else>{{ cn.phone_code }}</span>
                                </td>
                                <td class="p-2">
                                    <select
                                        v-if="editingCountryId === cn.id"
                                        v-model="
                                            editCountry.default_currency_id
                                        "
                                        class="h-7 rounded border px-1.5 text-xs"
                                    >
                                        <option value="">—</option>
                                        <option
                                            v-for="c in currencies"
                                            :key="c.id"
                                            :value="c.id"
                                        >
                                            {{ c.code }}
                                        </option>
                                    </select>
                                    <Badge v-else variant="outline">{{
                                        cn.currency_code ?? "—"
                                    }}</Badge>
                                </td>
                                <td class="p-2 font-mono">
                                    <Input
                                        v-if="editingCountryId === cn.id"
                                        v-model="editCountry.default_timezone"
                                        class="h-7 text-xs"
                                    />
                                    <span v-else>{{
                                        cn.default_timezone
                                    }}</span>
                                </td>
                                <td
                                    class="p-2 text-right space-x-2 whitespace-nowrap"
                                >
                                    <template v-if="editingCountryId === cn.id">
                                        <Button
                                            size="sm"
                                            @click="
                                                router.patch(
                                                    `/organization/countries/${cn.id}`,
                                                    editCountry,
                                                    {
                                                        onSuccess: () => {
                                                            editingCountryId =
                                                                null;
                                                        },
                                                    },
                                                )
                                            "
                                            >Save</Button
                                        >
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            @click="editingCountryId = null"
                                            >Cancel</Button
                                        >
                                    </template>
                                    <template v-else>
                                        <button
                                            type="button"
                                            class="text-emerald-700 font-medium underline"
                                            @click="
                                                () => {
                                                    editingCountryId = cn.id;
                                                    editCountry = {
                                                        iso2: cn.iso2,
                                                        iso3: cn.iso3,
                                                        name: cn.name,
                                                        phone_code:
                                                            cn.phone_code,
                                                        default_currency_id:
                                                            cn.default_currency_id ??
                                                            '',
                                                        default_timezone:
                                                            cn.default_timezone,
                                                    };
                                                }
                                            "
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            class="text-red-600 font-medium underline"
                                            @click="
                                                router.delete(
                                                    `/organization/countries/${cn.id}`,
                                                )
                                            "
                                        >
                                            Delete
                                        </button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="paginatedCountries.last_page > 1"
                    class="flex flex-wrap gap-1 pt-1"
                >
                    <template
                        v-for="(lnk, i) in paginatedCountries.links"
                        :key="i"
                    >
                        <Link
                            v-if="lnk.url"
                            :href="lnk.url"
                            class="px-2.5 py-1 rounded border"
                            :class="
                                lnk.active
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white'
                            "
                            v-html="lnk.label"
                        />
                    </template>
                </div>
            </CardContent>
        </Card>

        <!-- CURRENCIES CRUD + PAGINATION -->
        <Card class="xl:col-span-5">
            <CardHeader>
                <CardTitle class="text-base"
                    >Currencies ({{ paginatedCurrencies.total }})</CardTitle
                >
                <CardDescription
                    >Page {{ paginatedCurrencies.current_page }} of
                    {{ paginatedCurrencies.last_page }} · Used by Legal
                    Entities, Compensation & Payroll.</CardDescription
                >
            </CardHeader>
            <CardContent class="space-y-4 text-xs">
                <form
                    class="grid grid-cols-2 sm:grid-cols-4 gap-2 border-b pb-4"
                    @submit.prevent="
                        currencyForm.post('/organization/currencies', {
                            onSuccess: () => currencyForm.reset('code', 'name'),
                        })
                    "
                >
                    <Input
                        v-model="currencyForm.code"
                        placeholder="AED"
                        maxlength="10"
                        required
                    />
                    <Input
                        v-model="currencyForm.symbol"
                        placeholder="د.إ"
                        maxlength="10"
                        required
                    />
                    <Input
                        v-model="currencyForm.name"
                        placeholder="UAE Dirham"
                        class="col-span-2"
                        required
                    />
                    <Button
                        type="submit"
                        size="sm"
                        class="col-span-2 sm:col-span-4"
                        :disabled="currencyForm.processing"
                        >Add Currency</Button
                    >
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="border-b bg-slate-50 text-slate-600">
                            <tr>
                                <th class="p-2">Code</th>
                                <th class="p-2">Symbol</th>
                                <th class="p-2">Currency Name</th>
                                <th class="p-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="cur in paginatedCurrencies.data"
                                :key="cur.id"
                            >
                                <td class="p-2 font-mono font-semibold">
                                    <Input
                                        v-if="editingCurrencyId === cur.id"
                                        v-model="editCurrency.code"
                                        class="h-7 w-16 text-xs"
                                    />
                                    <span v-else>{{ cur.code }}</span>
                                </td>
                                <td class="p-2 font-mono">
                                    <Input
                                        v-if="editingCurrencyId === cur.id"
                                        v-model="editCurrency.symbol"
                                        class="h-7 w-12 text-xs"
                                    />
                                    <span v-else>{{ cur.symbol }}</span>
                                </td>
                                <td class="p-2">
                                    <Input
                                        v-if="editingCurrencyId === cur.id"
                                        v-model="editCurrency.name"
                                        class="h-7 text-xs"
                                    />
                                    <span v-else>{{ cur.name }}</span>
                                </td>
                                <td
                                    class="p-2 text-right space-x-2 whitespace-nowrap"
                                >
                                    <template
                                        v-if="editingCurrencyId === cur.id"
                                    >
                                        <Button
                                            size="sm"
                                            @click="
                                                router.patch(
                                                    `/organization/currencies/${cur.id}`,
                                                    editCurrency,
                                                    {
                                                        onSuccess: () => {
                                                            editingCurrencyId =
                                                                null;
                                                        },
                                                    },
                                                )
                                            "
                                            >Save</Button
                                        >
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            @click="editingCurrencyId = null"
                                            >Cancel</Button
                                        >
                                    </template>
                                    <template v-else>
                                        <button
                                            type="button"
                                            class="text-emerald-700 font-medium underline"
                                            @click="
                                                () => {
                                                    editingCurrencyId = cur.id;
                                                    editCurrency = {
                                                        code: cur.code,
                                                        name: cur.name,
                                                        symbol: cur.symbol,
                                                        decimal_places:
                                                            cur.decimal_places,
                                                    };
                                                }
                                            "
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            class="text-red-600 font-medium underline"
                                            @click="
                                                router.delete(
                                                    `/organization/currencies/${cur.id}`,
                                                )
                                            "
                                        >
                                            Delete
                                        </button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="paginatedCurrencies.last_page > 1"
                    class="flex flex-wrap gap-1 pt-1"
                >
                    <template
                        v-for="(lnk, i) in paginatedCurrencies.links"
                        :key="i"
                    >
                        <Link
                            v-if="lnk.url"
                            :href="lnk.url"
                            class="px-2.5 py-1 rounded border"
                            :class="
                                lnk.active
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white'
                            "
                            v-html="lnk.label"
                        />
                    </template>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
