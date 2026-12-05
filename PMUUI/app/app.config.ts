const field = "rounded-(--pmu-field-radius)";
const menu = {
  content: "rounded-(--pmu-menu-radius) bg-(--pmu-color-surface) shadow-xl",
  viewport: "p-(--pmu-menu-inset)",
  item: "before:rounded-(--pmu-field-radius)",
};
const panelInset = "p-(--pmu-panel-inset) sm:p-(--pmu-panel-inset)";

export default defineAppConfig({
  ui: {
    colors: {
      primary: '#2E4C6C',
    },
    formField: {
      slots: { help: 'mt-1 text-(--pmu-color-muted)' },
      variants: {
        orientation: {
          vertical: { container: 'mt-2' },
          horizontal: { root: 'gap-2' },
        },
      },
    },
    input: {
      slots: { base: field },
      variants: {
        size: {
          sm: { base: 'px-2 py-2 gap-2', leading: 'ps-2', trailing: 'pe-2' },
          md: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-4' },
          lg: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-4' },
          xl: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-4' },
        },
      },
      compoundVariants: [
        { size: ['md', 'lg', 'xl'], leading: true, class: 'ps-12' },
        { size: ['md', 'lg', 'xl'], trailing: true, class: 'pe-12' },
      ],
    },
    select: {
      slots: { ...menu, base: field },
      variants: {
        size: {
          sm: { base: 'px-2 py-2 gap-2', leading: 'ps-2', trailing: 'pe-2' },
          md: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-2' },
          lg: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-4' },
          xl: { base: 'px-4 py-2 gap-2', leading: 'ps-4', trailing: 'pe-4' },
        },
      },
    },
    selectMenu: {
      slots: { ...menu, base: field, itemTrailing: 'gap-2' },
      variants: {
        size: {
          sm: { base: 'px-2 py-2 gap-2', label: 'p-2 gap-2', item: 'p-2 gap-2', empty: 'p-2' },
          md: { base: 'px-4 py-2 gap-2', label: 'p-2 gap-2', item: 'p-2 gap-2', empty: 'p-4' },
          lg: { empty: 'p-4' },
          xl: { empty: 'p-4' },
        },
      },
    },
    textarea: {
      slots: { base: field },
      variants: {
        size: {
          sm: { base: 'px-2 py-2 gap-2' },
          md: { base: 'px-4 py-2 gap-2' },
          lg: { base: 'px-4 py-2 gap-2' },
          xl: { base: 'px-4 py-2 gap-2' },
        },
      },
    },
    inputNumber: {
      slots: { base: field },
      variants: {
        size: {
          sm: 'px-2 py-2 text-sm/4 gap-2',
          md: 'px-4 py-2 text-base/5 gap-2',
          lg: 'px-4 py-2 text-base/5 gap-2',
          xl: 'px-4 py-2 text-base gap-2',
        },
      },
    },
    alert: { slots: { root: 'gap-2', actions: 'gap-2' } },
    card: {
      slots: {
        root: "rounded-(--pmu-panel-radius) shadow-sm",
        header: panelInset,
        body: panelInset,
        footer: panelInset,
      },
    },
    modal: {
      slots: {
        content: "bg-(--pmu-color-surface) text-(--pmu-color-text)",
        header: `${panelInset} gap-2`,
        body: panelInset,
        footer: `${panelInset} flex-wrap justify-end gap-2`,
      },
      variants: {
        fullscreen: {
          false: { content: "rounded-(--pmu-panel-radius) shadow-xl" },
        },
      },
    },
    slideover: {
      slots: {
        content: "bg-(--pmu-color-surface) shadow-xl sm:shadow-xl",
        header: `${panelInset} gap-2`,
        body: panelInset,
        footer: `${panelInset} flex-wrap justify-end gap-2`,
      },
    },
    toast: {
      slots: { root: "rounded-(--pmu-panel-radius) bg-(--pmu-color-surface) shadow-xl gap-2" },
    },
    table: { slots: { th: 'py-4' } },
    dropdownMenu: {
      slots: { ...menu, itemTrailing: 'gap-2' },
      variants: {
        size: {
          sm: { label: 'p-2 gap-2', item: 'p-2 gap-2', empty: 'p-2', itemTrailingKbds: 'gap-1' },
          md: { label: 'p-2 gap-2', item: 'p-2 gap-2', empty: 'p-2', itemTrailingKbds: 'gap-1' },
          lg: { empty: 'p-4', itemTrailingKbds: 'gap-1' },
          xl: { empty: 'p-4' },
        },
      },
    },
    button: {
      variants: {
        size: {
          xs: { base: 'px-2 py-1 gap-1' },
          sm: { base: 'px-2 py-2 gap-2' },
          md: { base: 'px-4 py-2 gap-2 min-h-10' },
          lg: { base: 'px-4 py-2 gap-2 min-h-10' },
          xl: { base: 'px-4 py-2 gap-2 min-h-10' },
        },
      },
      compoundVariants: [
        {
          size: ['sm', 'md', 'lg', 'xl'],
          square: true,
          class: 'p-2 justify-center',
        },
        {
          color: 'info',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C]'
        },
        {
          color: 'info',
          variant: 'ghost',
          class: 'bg-white text-[#2E4C6C] hover:bg-[#0f263d] hover:text-white border border-[#2E4C6C]'
        },
        {
          color: 'primary',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C] hover:border hover:border-[#2E4C6C]'
        },
        {
          color: 'secondary',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C] hover:border hover:border-[#2E4C6C]'
        },
      ]
    },
    badge: {
      variants: {
        size: {
          xs: { base: 'py-1' },
          sm: { base: 'px-2' },
          lg: { base: 'gap-2' },
          xl: { base: 'px-2 gap-2' },
        },
      },
      compoundVariants: [
        {
          color: 'info',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C]'
        },
        {
          color: 'info',
          variant: 'ghost',
          class: 'bg-white text-[#2E4C6C] hover:bg-[#0f263d] hover:text-white border border-[#2E4C6C]'
        },
        {
          color: 'primary',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C] hover:border hover:border-[#2E4C6C]'
        },
        {
          color: 'secondary',
          class: 'bg-[#2E4C6C] text-white hover:bg-white hover:text-[#2E4C6C] hover:border hover:border-[#2E4C6C]'
        },
      ]
    },
    text:{
        primary: '#2E4C6C',
    }
  }
})
