<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\AtelierKo;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 component collection of the Atelier Kō theme (Architecture.md §4):
 * Resources/Private/Themes/AtelierKo/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html,
 * used as <atelierko:molecule.productCard …/> with
 * xmlns:atelierko="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/AtelierKo/ComponentCollection".
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/AtelierKo/Components/'),
        ]);

        return $templatePaths;
    }
}
