export type AllocationAction = "restock" | "purchase" | "replace" | "repair";

export type Allocation = {
  item_id: number;
  action: AllocationAction;
  urgent: boolean;
  quantity: number | null;
  incoming_quantity: number;
  unit_cost: number | null;
  reason: string | null;
};

export type AllocationStock = {
  item_id: number;
  item_name: string;
  inventory_category: string | null;
  category_type: string;
  current_quantity: number;
  replenishment_target: number | null;
  stock_status: string;
  status?: string;
  unit: string;
  unit_cost: number | null;
};

export const allocationCategories = {
  all: "All Categories",
  equipment: "Equipment",
  materials: "Materials",
  supplies: "Office Supplies",
};

export function allocationCategory(item: AllocationStock) {
  const label = item.category_type.toLowerCase();
  if (item.inventory_category === "equipment" || label === "equipment") return "equipment";
  if (label === "materials") return "materials";
  if (label === "office supplies" || label === "supplies") return "supplies";
  return item.inventory_category ?? "";
}

export function defaultAllocation(item: AllocationStock): Allocation {
  const unavailable = item.status === "damaged" || ["out_of_stock", "low_stock"].includes(item.stock_status);
  const equipment = allocationCategory(item) === "equipment";
  return {
    item_id: item.item_id,
    action: equipment ? (item.status === "damaged" ? "repair" : "purchase") : "restock",
    urgent: unavailable,
    quantity: null,
    incoming_quantity: 0,
    unit_cost: null,
    reason: null,
  };
}

export function estimateAllocation(item: AllocationStock, allocation: Allocation) {
  const { action } = allocation;
  const repair = action === "repair";
  const maximum = item.replenishment_target;
  const usesTarget = !repair && item.status !== "damaged" && maximum != null;
  const quantity = usesTarget
    ? Math.max(0, maximum - item.current_quantity)
    : allocation.quantity;
  const unitCost = usesTarget ? item.unit_cost : allocation.unit_cost ?? (repair ? null : item.unit_cost);
  const quoteNeeded = (repair ? quantity !== 0 : (quantity ?? 0) > 0) && unitCost === null;
  const cost = quantity === 0 ? 0
    : unitCost === null ? null
      : repair ? unitCost
        : quantity === null ? null : Math.round(quantity * unitCost * 100) / 100;
  return { item, allocation, quantity, quoteNeeded, cost, needsMaximum: !repair && maximum == null && quantity === null };
}

export function budgetAllocation(item: AllocationStock, saved?: Allocation) {
  if (item.status === "inactive") return null;
  const automatic = defaultAllocation(item);
  const allocation = saved ?? automatic;
  const manualUrgent = saved?.urgent && ((saved.quantity ?? 0) > 0 || saved.action === "repair");
  const belowMaximum = item.replenishment_target != null && item.current_quantity < item.replenishment_target;
  if (!automatic.urgent && !manualUrgent && !belowMaximum) return null;

  const estimate = estimateAllocation(item, allocation);
  return estimate.quantity === 0 ? null : estimate;
}
