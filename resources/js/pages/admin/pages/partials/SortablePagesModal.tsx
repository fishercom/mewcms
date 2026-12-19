import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { CmsPage } from '@/types/models/cms-page';
import axios from 'axios';
import { useEffect, useState } from 'react';
import { ReactSortable } from 'react-sortablejs';

interface SortablePagesModalProps {
    isOpen: boolean;
    onClose: () => void;
    pages: CmsPage[];
}

export default function SortablePagesModal({ isOpen, onClose, pages }: SortablePagesModalProps) {
    const [sortedPages, setSortedPages] = useState<CmsPage[]>([]);

    useEffect(() => {
        setSortedPages(pages);
    }, [pages]);

    const handleSort = (sortedList: CmsPage[]) => {
        setSortedPages(sortedList);
    };

    const handleSave = () => {
        axios
            .post(route('pages.sort'), { pages: sortedPages })
            .then(() => {
                onClose();
            })
            .catch((error) => {
                console.error('Error saving sorted pages:', error);
            });
    };

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Ordenar Artículos')}</DialogTitle>
                    <DialogDescription>{t('Arrastra y suelta los artículos para cambiar su orden.')}</DialogDescription>
                </DialogHeader>
                <div className="p-4">
                    <ReactSortable list={sortedPages} setList={handleSort}>
                        {sortedPages.map((page) => (
                            <div key={page.id} className="my-1 cursor-move rounded border p-2">
                                {page.title}
                            </div>
                        ))}
                    </ReactSortable>
                </div>
                <DialogFooter>
                    <Button onClick={onClose} variant="outline">
                        {t('Cancelar')}
                    </Button>
                    <Button onClick={handleSave}>{t('Guardar')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
