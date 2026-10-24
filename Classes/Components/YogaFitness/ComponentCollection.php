<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\YogaFitness;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 components of the Yoga Fitness theme (Architecture.md §4):
 * Resources/Private/Themes/YogaFitness/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html,
 * used as <yogafitness:atom.icon …/> with the per-file namespace
 * xmlns:yogafitness="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/YogaFitness/ComponentCollection".
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/YogaFitness/Components/'),
        ]);

        return $templatePaths;
    }
}
