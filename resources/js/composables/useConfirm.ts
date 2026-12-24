export interface ConfirmOptions {
    /** Heading of the dialog; without it only the message is shown */
    title?: string;
    /** Text of the confirm button (default "OK") */
    confirmLabel?: string;
    /** Red confirm button, for deleting */
    danger?: boolean;
}

export function confirmDialog(
    message: string,
    options: ConfirmOptions = {},
): Promise<boolean> {
    return new Promise((resolve) => {
        const event = new CustomEvent('app:confirm:open', {
            detail: { message, resolve, ...options },
        });
        window.dispatchEvent(event);
    });
}
