import { PropsWithChildren, useState } from "react";
import Header  from "../components/navigation/Header";
import Sidebar from "../components/navigation/Sidebar";

export default function MainLayout({ children }: PropsWithChildren) {
    const [isMobileSidebarOpen, setIsMobileSidebarOpen] = useState(false);

    return (
        <div className="ledger-shell flex h-dvh bg-zinc-700 overflow-hidden">
            <Sidebar
                isMobileOpen={isMobileSidebarOpen}
                onClose={() => setIsMobileSidebarOpen(false)}
            />

            <div className="flex-1 flex flex-col min-w-0">
                <Header onOpenSidebar={() => setIsMobileSidebarOpen(true)} />

                <main className="px-4 py-6 md:px-8 md:py-8 bg-zinc-700 overflow-y-auto flex-1">
                    <div className="ledger-content">{children}</div>
                </main>
            </div>
        </div>
    );
}