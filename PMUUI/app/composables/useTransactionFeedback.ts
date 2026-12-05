import { useToast } from "#imports";

export type TransactionReceipt = {
  id: number;
  or_number: string | null;
};

export type TransactionResponse<T extends TransactionReceipt = TransactionReceipt> = T | { data: T };

export function unwrapTransaction<T extends TransactionReceipt>(response: TransactionResponse<T>): T {
  return "data" in response ? response.data : response;
}

export function receiptFeedback(orNumber: string | null | undefined) {
  return orNumber
    ? `Official receipt (OR) number ${orNumber} is on file.`
    : "No official receipt (OR) number is on file.";
}

export function useTransactionFeedback() {
  const toast = useToast();

  return (transaction: TransactionReceipt, editing: boolean, view?: () => void) => toast.add({
    title: editing ? "Transaction updated" : "Transaction created",
    description: receiptFeedback(transaction.or_number),
    icon: "i-lucide-circle-check",
    color: "success",
    duration: 8000,
    actions: view ? [{ label: "View transaction", color: "neutral", variant: "outline", onClick: view }] : [],
  });
}
