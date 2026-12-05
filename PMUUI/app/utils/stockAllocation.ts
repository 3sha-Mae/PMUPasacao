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
  recommended_min: number;
  stock_status: string;
  unit: string;
  unit_cost: number | null;
  suggested_order: number | null;
  action: string;
  reason: string;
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
  const unavailable = ["out_of_stock", "low_stock", "damaged"].includes(item.stock_status);
  const equipment = allocationCategory(item) === "equipment";
  return {
    item_id: item.item_id,
    action: equipment ? (item.stock_status === "damaged" ? "repair" : "purchase") : "restock",
    urgent: unavailable,
    quantity: null,
    incoming_quantity: 0,
    unit_cost: null,
    reason: null,
  };
}

export function needsAllocation(item: AllocationStock): boolean {
  return item.stock_status === "out_of_stock" || item.stock_status === "low_stock"
    || (item.stock_status === "damaged" && allocationCategory(item) === "equipment")
    || (item.suggested_order ?? 0) > 0;
}

export function estimateAllocation(item: AllocationStock, allocation: Allocation, useStockForecast: boolean) {
  const { action, incoming_quantity: incoming } = allocation;
  const repair = action === "repair";
  const stockSuggestion = action === "restock" && useStockForecast ? item.suggested_order : null;
  const quantity = allocation.quantity ?? (stockSuggestion === null ? null : Math.max(0, stockSuggestion - incoming));
  const unitCost = allocation.unit_cost ?? (repair ? null : item.unit_cost);
  const quoteNeeded = quantity !== 0 && unitCost === null;
  const cost = quantity === 0 ? 0
    : unitCost === null ? null
      : repair ? unitCost
        : quantity === null ? null : Math.round(quantity * unitCost * 100) / 100;
  return { item, allocation, quantity, unitCost, quoteNeeded, cost };
}
