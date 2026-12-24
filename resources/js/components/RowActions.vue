<template>
    <div class="d-flex align-items-center gap-2" :class="{ 'justify-content-center': center }">
        <slot name="before"></slot>
        <router-link v-if="viewTo && canView" :to="viewTo" class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
            <i class="bi bi-eye"></i>
        </router-link>
        <button v-else-if="hasListener('onView') && canView" type="button" class="figma-action-btn"
            v-b-tooltip.hover :title="__('view')" @click="$emit('view')">
            <i class="bi bi-eye"></i>
        </button>

        <router-link v-if="editTo && canEdit" :to="editTo" class="figma-action-btn" v-b-tooltip.hover :title="__('edit')">
            <base-icon name="edit icon" hoverName="edit Hover" width="24" height="24" />
        </router-link>
        <button v-else-if="hasListener('onEdit') && canEdit" type="button" class="figma-action-btn"
            v-b-tooltip.hover :title="__('edit')" @click="$emit('edit')">
            <base-icon name="edit icon" hoverName="edit Hover" width="24" height="24" />
        </button>

        <slot></slot>

        <button v-if="hasListener('onDelete') && canDelete" type="button" class="figma-action-btn figma-delete-btn"
            :disabled="deleting" v-b-tooltip.hover :title="deleteLabel || __('delete')" @click="$emit('delete')">
            <b-spinner v-if="deleting" small></b-spinner>
            <base-icon v-else name="Type=Default" hoverName="Type=Hover" width="24" height="24" />
        </button>
    </div>
</template>

<script>
/**
 * View / edit / delete buttons of a list row or card.
 *
 *   <row-actions :edit-to="{ name: 'EditSeller', params: { id: item.id } }" :can-edit="$can('seller_update')"
 *       :can-delete="$can('seller_delete')" @delete="deleteSeller(index, item.id)" />
 *
 * A button shows only when its target (view-to / edit-to) or listener (@view / @edit / @delete) is
 * given AND its can-* flag is true. Extra buttons go in the default slot (between edit and delete)
 * or the `before` slot.
 */
export default {
    name: 'RowActions',
    props: {
        viewTo: { type: [String, Object], default: null },
        editTo: { type: [String, Object], default: null },
        canView: { type: Boolean, default: true },
        canEdit: { type: Boolean, default: true },
        canDelete: { type: Boolean, default: true },
        deleting: { type: Boolean, default: false },
        deleteLabel: { type: String, default: '' },
        center: { type: Boolean, default: false },
    },
    emits: ['view', 'edit', 'delete'],
    methods: {
        // Declared emits are not in $attrs, so check the vnode props for a bound listener.
        hasListener(name) {
            const p = this.$.vnode.props || {};
            return !!p[name];
        },
    },
};
</script>
