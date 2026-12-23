import { Eraser, PenLine } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';

import { PrimaryButton } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const INK = '#0f172a';
const LINE_WIDTH = 2.4;
// Space kept around the ink when the signature is cropped, in CSS pixels.
const PADDING = 12;

/**
 * A dialog to sign with the mouse, a pen or a finger. onUse(file) gets the
 * signature as a PNG cropped to the ink, on a transparent background.
 */
export default function SignaturePadDialog({ open, onOpenChange, onUse }) {
    const canvasRef = useRef(null);
    const lastPoint = useRef(null);
    // The box around the ink so far, in CSS pixels: { left, top, right, bottom }.
    const inkBox = useRef(null);
    const [hasInk, setHasInk] = useState(false);
    const [isSaving, setIsSaving] = useState(false);

    // Size the canvas to its box at the screen's pixel density each time it appears.
    const attachCanvas = useCallback((canvas) => {
        canvasRef.current = canvas;
        if (!canvas) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        canvas.width = Math.round(canvas.offsetWidth * ratio);
        canvas.height = Math.round(canvas.offsetHeight * ratio);

        const context = canvas.getContext('2d');
        context.scale(ratio, ratio);
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.lineWidth = LINE_WIDTH;
        context.strokeStyle = INK;
        context.fillStyle = INK;

        inkBox.current = null;
        lastPoint.current = null;
        setHasInk(false);
    }, []);

    // Where the pointer is on the canvas, in CSS pixels (also while the dialog zooms in).
    const pointFrom = (event) => {
        const canvas = canvasRef.current;
        const rect = canvas.getBoundingClientRect();

        return {
            x: ((event.clientX - rect.left) * canvas.offsetWidth) / rect.width,
            y: ((event.clientY - rect.top) * canvas.offsetHeight) / rect.height,
        };
    };

    const growInkBox = ({ x, y }) => {
        const box = inkBox.current;
        inkBox.current = box
            ? { left: Math.min(box.left, x), top: Math.min(box.top, y), right: Math.max(box.right, x), bottom: Math.max(box.bottom, y) }
            : { left: x, top: y, right: x, bottom: y };
    };

    const handlePointerDown = (event) => {
        if (event.button !== 0 && event.pointerType === 'mouse') {
            return;
        }

        event.preventDefault();
        event.currentTarget.setPointerCapture(event.pointerId);

        const point = pointFrom(event);
        const context = canvasRef.current.getContext('2d');
        // A dot, so that a tap leaves a mark too.
        context.beginPath();
        context.arc(point.x, point.y, LINE_WIDTH / 2, 0, Math.PI * 2);
        context.fill();

        lastPoint.current = point;
        growInkBox(point);
        setHasInk(true);
    };

    const handlePointerMove = (event) => {
        if (!lastPoint.current) {
            return;
        }

        const context = canvasRef.current.getContext('2d');
        // Every position since the last event, for smooth fast strokes.
        const events = event.nativeEvent.getCoalescedEvents?.() || [event.nativeEvent];

        context.beginPath();
        context.moveTo(lastPoint.current.x, lastPoint.current.y);
        events.forEach((moved) => {
            const point = pointFrom(moved);
            context.lineTo(point.x, point.y);
            growInkBox(point);
            lastPoint.current = point;
        });
        context.stroke();
    };

    const endStroke = () => {
        lastPoint.current = null;
    };

    const clear = () => {
        const canvas = canvasRef.current;
        const context = canvas.getContext('2d');
        context.save();
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.restore();

        inkBox.current = null;
        setHasInk(false);
    };

    const applySignature = () => {
        const canvas = canvasRef.current;
        const box = inkBox.current;
        if (!canvas || !box) {
            return;
        }

        const ratio = canvas.width / canvas.offsetWidth;
        const left = Math.max(0, Math.floor((box.left - PADDING) * ratio));
        const top = Math.max(0, Math.floor((box.top - PADDING) * ratio));
        const right = Math.min(canvas.width, Math.ceil((box.right + PADDING) * ratio));
        const bottom = Math.min(canvas.height, Math.ceil((box.bottom + PADDING) * ratio));

        const cropped = document.createElement('canvas');
        cropped.width = Math.max(1, right - left);
        cropped.height = Math.max(1, bottom - top);
        cropped.getContext('2d').drawImage(canvas, left, top, cropped.width, cropped.height, 0, 0, cropped.width, cropped.height);

        setIsSaving(true);
        cropped.toBlob((blob) => {
            setIsSaving(false);
            if (blob) {
                onUse(new File([blob], 'signature.png', { type: 'image/png' }));
                onOpenChange(false);
            }
        }, 'image/png');
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <PenLine className="h-5 w-5 text-blue-600" /> Draw your signature
                    </DialogTitle>
                    <DialogDescription>Sign in the box with your mouse, a pen or your finger.</DialogDescription>
                </DialogHeader>

                <div className="relative">
                    <canvas
                        ref={attachCanvas}
                        className="block h-48 w-full cursor-crosshair touch-none rounded-xl border border-dashed border-slate-300 bg-white"
                        onPointerDown={handlePointerDown}
                        onPointerMove={handlePointerMove}
                        onPointerUp={endStroke}
                        onPointerCancel={endStroke}
                        aria-label="Signature pad"
                    />
                    {/* The line to sign on; not part of the signature. */}
                    <div className="pointer-events-none absolute right-8 bottom-10 left-8 border-b border-slate-200" />
                    {!hasInk && (
                        <span className="pointer-events-none absolute inset-x-0 bottom-4 text-center text-xs text-slate-400">
                            Sign above the line
                        </span>
                    )}
                </div>

                <DialogFooter className="gap-2 sm:justify-between">
                    <Button type="button" variant="outline" className="rounded-xl" onClick={clear} disabled={!hasInk || isSaving}>
                        <Eraser /> Clear
                    </Button>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row">
                        <Button type="button" variant="outline" className="rounded-xl" onClick={() => onOpenChange(false)} disabled={isSaving}>
                            Cancel
                        </Button>
                        <PrimaryButton type="button" onClick={applySignature} disabled={!hasInk || isSaving}>
                            <PenLine /> Use Signature
                        </PrimaryButton>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
