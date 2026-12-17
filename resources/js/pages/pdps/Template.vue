<script setup lang="ts">
// A skill template's own page (read-only): the description, then its skills with
// "Why it matters", the win criteria and their links. "Add to My PDP" copies them.
import CriterionLinkChips from '@/components/pdps/CriterionLinkChips.vue';
import AssignTemplateModal from '@/components/pdps/modals/AssignTemplateModal.vue';
import WhyItMatters from '@/components/pdps/WhyItMatters.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { parseCriteriaItems } from '@/utils/criteria';
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    template: {
        key: string;
        title: string;
        description?: string | null;
        skills_count: number;
        skills: {
            key: string;
            skill: string;
            description?: string | null;
            why?: string | null;
            criteria?: string | null;
        }[];
    };
}>();

const BACK = { label: 'Skill Templates', href: '/pdps/templates' };
const skills = computed(() =>
    props.template.skills.map((s) => ({
        ...s,
        items: parseCriteriaItems(s.criteria ?? ''),
    })),
);
const countText = computed(
    () =>
        `${props.template.skills_count} ${props.template.skills_count === 1 ? 'skill' : 'skills'}`,
);
const showAssign = ref(false);
</script>

<template>
    <Head :title="template.title" />
    <AppLayout :title="template.title" :back="BACK">
        <template #header-meta>
            <span class="text-sm text-muted-foreground"
                >{{ countText }} · read-only</span
            >
        </template>

        <div class="space-y-5 p-4 md:p-6">
            <section
                v-if="template.description"
                class="rounded-xl border p-5"
                aria-labelledby="tpl-description"
            >
                <h2 id="tpl-description" class="text-sm font-semibold">
                    Description
                </h2>
                <p class="mt-1 text-sm whitespace-pre-line">
                    {{ template.description }}
                </p>
            </section>

            <section
                class="rounded-xl border p-5"
                aria-labelledby="tpl-skills"
                data-test="template-skills"
            >
                <h2
                    id="tpl-skills"
                    class="mb-3 flex items-center gap-2 text-base font-semibold"
                >
                    Skill items
                    <span
                        class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                        >{{ template.skills_count }}</span
                    >
                </h2>
                <ol v-if="skills.length" class="space-y-3">
                    <li
                        v-for="(s, i) in skills"
                        :key="i"
                        class="rounded-lg border bg-muted/20 p-4"
                        :data-test="`template-skill-${i + 1}`"
                    >
                        <WhyItMatters :text="s.why">
                            <h3 class="text-sm font-semibold">
                                Skill {{ i + 1 }}:
                                {{ s.skill || 'Untitled skill' }}
                            </h3>
                            <p
                                v-if="s.description"
                                class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ s.description }}
                            </p>
                        </WhyItMatters>
                        <h4 class="mt-3 text-sm font-semibold">Win Criteria</h4>
                        <ul
                            v-if="s.items.length"
                            class="mt-1 list-disc space-y-1 pl-5 text-sm"
                        >
                            <li v-for="(c, ci) in s.items" :key="ci">
                                {{ c.text }}
                                <CriterionLinkChips :links="c.links" />
                            </li>
                        </ul>
                        <p v-else class="mt-1 text-sm text-muted-foreground">
                            No criteria
                        </p>
                    </li>
                </ol>
                <p v-else class="text-sm text-muted-foreground">
                    This template has no skills yet.
                </p>
            </section>

            <div class="flex flex-wrap justify-end gap-2">
                <Link
                    href="/pdps/templates"
                    class="rounded-md border px-3 py-2 text-sm font-medium hover:bg-muted"
                    >Back to Skill Templates</Link
                >
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground shadow-sm hover:opacity-90"
                    data-test="template-add-to-pdp"
                    @click="showAssign = true"
                >
                    <Plus class="size-4" aria-hidden="true" /> Add to My PDP
                </button>
            </div>
        </div>

        <AssignTemplateModal
            :open="showAssign"
            :template-key="showAssign ? template.key : null"
            @update:open="showAssign = $event"
        />
    </AppLayout>
</template>
