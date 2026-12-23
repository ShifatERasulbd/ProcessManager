import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Check, Download, Pencil, Send } from 'lucide-react';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader, PrimaryButton } from '@/components/layout/page';
import OrderDetailsDocument from '@/components/order/detailsDocument';
import { orderStatus } from '@/components/order/orderOptions';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';

import { approveOrder, fetchOrderDetails } from './api';

/** The PDF's file name, which browsers take from the page title: "Order 123 - Shifat E Rasul - Lefties". */
function pdfTitle(order) {
    return ['Order', order.style, '-', order.customer?.name, '-', order.buying_office?.name]
        .filter(Boolean)
        .join(' ')
        .replace(/[\\/:*?"<>|]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * Everything about one order, with a PDF of it. A superior approves the
 * order here once IE, CAD, the sample and the sourcing are all done (the
 * approval email, sent when the last of them is done, links here).
 */
export default function OrderDetails() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, can, user } = useAppContext();
    const [details, setDetails] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [confirmApprove, setConfirmApprove] = useState(false);
    const [isApproving, setIsApproving] = useState(false);

    useEffect(() => {
        setPageTitle('Order Details');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchOrderDetails(id);
                if (!ignore) {
                    setDetails(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.status === 404 ? 'This order does not exist or was deleted.' : error.message || 'Failed to load the order.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        load();

        return () => {
            ignore = true;
        };
    }, [id]);

    const order = details?.order;
    const isApproved = order?.approval === 'approved';
    // Only superiors approve, and only at the end of the process: once IE, CAD, the sample and the sourcing are all done.
    const canApprove = Boolean(user?.is_superior) && order && orderStatus(order) === 'pending';

    const handleApprove = async () => {
        setIsApproving(true);
        setErrorMessage('');

        try {
            await approveOrder(order.id);
            // Reloaded for who approved it and when.
            setDetails(await fetchOrderDetails(id));
            toast.success('Order approved. It is now under the Approved tab.', { style: { color: '#16a34a' } });
            setConfirmApprove(false);
        } catch (error) {
            const message = error.message || 'Failed to approve the order.';
            setErrorMessage(message);
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setIsApproving(false);
        }
    };
    // Back to the tab the order is listed under.
    const listPath = order ? `/order?status=${orderStatus(order)}` : '/order';

    // The browser's print window makes the PDF ("Save as PDF"); the page title becomes its file name.
    const downloadPdf = () => {
        const previousTitle = document.title;
        const restoreTitle = () => {
            document.title = previousTitle;
            window.removeEventListener('afterprint', restoreTitle);
        };

        document.title = pdfTitle(order);
        window.addEventListener('afterprint', restoreTitle);
        window.print();
    };

    return (
        <div className="space-y-6">
            <div className="print:hidden">
                <PageHeader
                    backTo={listPath}
                    backLabel="Back to Orders"
                    eyebrow="Order Management"
                    title="Order Details"
                    description={
                        order
                            ? `${order.customer?.name} · Style ${order.style} · ${order.item_name}`
                            : 'Everything about the order, with a PDF of it.'
                    }
                    actions={
                        order && (
                            <>
                                {canApprove && (
                                    <Button
                                        className="h-10 rounded-xl bg-emerald-600 text-white hover:bg-emerald-700"
                                        onClick={() => setConfirmApprove(true)}
                                    >
                                        <Check /> Approve
                                    </Button>
                                )}
                                {can('update-orders') && (
                                    <Button variant="outline" className="h-10 rounded-xl" onClick={() => navigate(`/order/${order.id}/edit`)}>
                                        <Pencil /> Edit Order
                                    </Button>
                                )}
                                {isApproved && can('update-orders') && (
                                    <Button
                                        variant="outline"
                                        className="h-10 rounded-xl"
                                        onClick={() => navigate(`/order/${order.id}/email-suppliers`)}
                                    >
                                        <Send /> Email Suppliers
                                    </Button>
                                )}
                                <PrimaryButton className="h-10 px-5" onClick={downloadPdf} title="Opens the print window: choose “Save as PDF”.">
                                    <Download /> Download PDF
                                </PrimaryButton>
                            </>
                        )
                    }
                />
            </div>

            {errorMessage && (
                <InlineAlert tone="red" className="print:hidden">
                    {errorMessage}
                </InlineAlert>
            )}

            {isLoading ? <LoadingState label="Loading order..." /> : details && <OrderDetailsDocument details={details} />}

            <AlertDialog open={confirmApprove} onOpenChange={(open) => !open && !isApproving && setConfirmApprove(false)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Approve order?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Approve the order for{' '}
                            <strong>
                                {order?.customer?.name}, style {order?.style}
                            </strong>
                            ? IE, CAD, the sample and the sourcing are all done; {order?.creator?.name ?? 'the merchandiser'} will be emailed that it is approved.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isApproving}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                            disabled={isApproving}
                            onClick={(event) => {
                                // Keep the dialog open until the request finishes.
                                event.preventDefault();
                                handleApprove();
                            }}
                        >
                            {isApproving ? 'Approving...' : 'Approve'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
